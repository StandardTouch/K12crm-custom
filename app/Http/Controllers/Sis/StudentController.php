<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\Family;
use App\Models\Grade;
use App\Models\Section;
use App\Models\Sis\Enrollment;
use App\Models\Sis\SectionPlacement;
use App\Models\Student;
use App\Services\Sis\Sis;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\SisSections;
use App\Services\Sis\StudentProfile;
use App\Services\Sis\Students;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Students: search, the basic profile (overview and enrolment history), direct registration and placement. */
class StudentController extends Controller
{
    /** Profile tab group per StudentTabs key. Anything not listed sits under the record group. */
    private const TAB_GROUPS = [
        'overview' => 'record', 'history' => 'record', 'family' => 'record', 'documents' => 'record', 'lifecycle' => 'record', 'audit' => 'record',
        'attendance' => 'learning', 'grades' => 'learning', 'progress' => 'learning', 'reports' => 'learning', 'achievements' => 'learning',
        'safety' => 'care', 'wellbeing' => 'care', 'fees' => 'finance',
    ];

    public const ID_TYPES = ['national', 'iqama', 'emirates_id', 'civil', 'passport'];

    public function index(Request $request)
    {
        $this->must('sis_students.view');
        $user = auth('web')->user();
        $today = Carbon::today()->toDateString();
        $q = trim((string) $request->query('q', ''));
        $gradeId = $request->query('grade');
        $sectionId = $request->query('section');
        $status = (string) $request->query('status', '');

        $students = SisPolicy::scopeStudents(Student::query(), $user)
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('first_name', 'like', "%{$q}%")->orWhere('last_name', 'like', "%{$q}%")
                ->orWhere('first_name_ar', 'like', "%{$q}%")->orWhere('last_name_ar', 'like', "%{$q}%")->orWhere('student_no', 'like', "%{$q}%")))
            ->when($status !== '', fn ($b) => $b->where('sis_status', $status))
            ->when($gradeId, fn ($b) => $b->whereIn('students.id', Enrollment::where('status', 'active')->where('grade_id', $gradeId)->select('student_id')))
            ->when($sectionId, fn ($b) => $b->whereIn('students.id', SectionPlacement::onDate($today)->where('section_id', $sectionId)->select('student_id')))
            ->with(['enrollments' => fn ($e) => $e->where('status', 'active')->with('grade:id,name')->orderByDesc('starts_on'),
                'placements' => fn ($p) => $p->onDate($today)->with('section:id,name')])
            ->orderBy('first_name')->orderBy('last_name')
            ->paginate(50)->withQueryString();

        $year = Sis::currentYear();

        return Inertia::render('Sis/Students/Index', [
            'filters' => ['q' => $q, 'grade' => $gradeId, 'section' => $sectionId, 'status' => $status],
            'students' => $students->through(fn (Student $s) => [
                'id' => $s->id,
                'studentNo' => $s->student_no,
                'name' => $s->fullName(),
                'nameAr' => trim(($s->first_name_ar ?? '').' '.($s->last_name_ar ?? '')) ?: null,
                'grade' => $s->enrollments->first()?->grade?->name,
                'section' => $s->placements->first()?->section?->name,
                'status' => $s->sis_status,
            ]),
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name']),
            'sections' => $year ? SisSections::forYear($year, SisPolicy::campusIds($user))->map(fn (Section $s) => ['id' => $s->id, 'name' => $s->name, 'grade' => $s->grade?->name]) : [],
            'statuses' => ['pending', 'active', 'withdrawn', 'transferred', 'graduated', 'archived'],
            'canCreate' => (bool) $user?->can('sis_students.create'),
        ]);
    }

    public function create()
    {
        $this->must('sis_students.create');
        $user = auth('web')->user();
        $year = Sis::currentYear();
        $campusIds = SisPolicy::campusIds($user);

        return Inertia::render('Sis/Students/Create', [
            'year' => $year ? ['id' => $year->id, 'name' => $year->name] : null,
            'campuses' => Campus::when($campusIds !== null, fn ($q) => $q->whereIn('id', $campusIds))->orderBy('name')->get(['id', 'name']),
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name']),
            'families' => Family::with('guardians:id,family_id,name')->orderBy('name')->limit(300)->get(['id', 'name', 'primary_phone'])
                ->map(fn (Family $f) => ['id' => $f->id, 'name' => $f->name, 'phone' => $f->primary_phone, 'guardians' => $f->guardians->pluck('name')]),
            'sections' => $year ? SisSections::forYear($year, $campusIds)->map(fn (Section $s) => ['id' => $s->id, 'name' => $s->name, 'campusId' => $s->campus_id, 'gradeId' => $s->grade_id]) : [],
            'idTypes' => self::ID_TYPES,
        ]);
    }

    public function store(Request $request)
    {
        $this->must('sis_students.create');
        $schoolId = Tenant::id();

        $data = $request->validate([
            'family_mode' => ['required', Rule::in(['existing', 'new'])],
            'family_id' => ['nullable', 'required_if:family_mode,existing', 'integer', Rule::exists('families', 'id')->where('school_id', $schoolId)],
            'family_name' => ['nullable', 'required_if:family_mode,new', 'string', 'max:120'],
            'guardian_name' => ['nullable', 'required_if:family_mode,new', 'string', 'max:120'],
            'guardian_relationship' => ['nullable', 'string', 'max:30'],
            'guardian_phone' => ['nullable', 'string', 'max:30'],
            'guardian_email' => ['nullable', 'email', 'max:120'],
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'first_name_ar' => ['nullable', 'string', 'max:80'],
            'last_name_ar' => ['nullable', 'string', 'max:80'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'gender' => ['nullable', 'string', 'max:10'],
            'nationality' => ['nullable', 'string', 'max:60'],
            'id_type' => ['nullable', Rule::in(self::ID_TYPES)],
            'national_id' => ['nullable', 'string', 'max:30'],
            'campus_id' => ['required', Rule::exists('campuses', 'id')->where('school_id', $schoolId)],
            'grade_id' => ['required', Rule::exists('grades', 'id')->where('school_id', $schoolId)],
            'section_id' => ['nullable', 'integer', Rule::exists('sections', 'id')->where('school_id', $schoolId)],
            'duplicate_reason' => ['nullable', 'string', 'min:5', 'max:255'],
        ]);
        if ($data['family_mode'] === 'existing') {
            $data['family_name'] = null;
        } else {
            $data['family_id'] = null;
        }

        // A possible match must be explained before a second record is made for the same child.
        $matches = Students::possibleDuplicates($data);
        if ($matches->isNotEmpty() && blank($data['duplicate_reason'] ?? null)) {
            return back()->withInput()->withErrors(['duplicate' => __('sis_students.error_possible_duplicate', [
                'names' => $matches->map(fn ($m) => $m['name'].' ('.($m['student_no'] ?? '-').')')->join(', '),
            ])]);
        }

        try {
            $student = Students::registerDirect($data, auth('web')->user());
        } catch (SisRuleException $e) {
            return back()->withInput()->withErrors(['campus_id' => $e->getMessage()]);
        }

        return redirect()->route('sis.students.show', $student->id)->with('success', __('sis_students.flash_registered'));
    }

    public function show(Request $request)
    {
        $this->must('sis_students.view');
        $user = auth('web')->user();
        $student = Student::with(['family:id,name,primary_phone', 'guardians'])->findOrFail($request->route('student'));
        if (! SisPolicy::canSeeStudent($user, $student)) {
            abort(404);
        }

        $today = Carbon::today()->toDateString();
        $slotTabs = \App\Services\Sis\Slots\Slots::for(\App\Services\Sis\Slots\Slots::STUDENT_TABS, $user, $student);
        $wanted = (string) $request->query('tab', 'overview');
        $tab = in_array($wanted, ['overview', 'history'], true) || \App\Services\Sis\Slots\Slots::find($slotTabs, $wanted) ? $wanted : 'overview';
        $enrollments = Enrollment::with(['academicYear:id,name', 'grade:id,name', 'campus:id,name', 'application:id,ref_no'])
            ->where('student_id', $student->id)->orderByDesc('starts_on')->get();
        $current = $enrollments->firstWhere('status', 'active');
        $placement = SectionPlacement::with('section.grade:id,name')->where('student_id', $student->id)->onDate($today)->orderByDesc('starts_on')->first();
        $homeroom = $placement ? SisSections::homeroomOn($placement->section, $today) : null;

        $canEdit = (bool) $user->can('sis_students.edit');
        $sections = [];
        if ($canEdit && $current) {
            $sectionYear = \App\Models\Sis\AcademicYear::find($current->academic_year_id);
            $sections = $sectionYear
                ? SisSections::forPlacement($sectionYear, $current->campus_id, $current->grade_id)
                    ->map(fn (Section $s) => ['id' => $s->id, 'name' => $s->name, 'grade' => $s->grade?->name])->values()
                : [];
        }

        // Extra tabs added by other SIS areas (App\Services\Sis\Slots\StudentTabs).
        $activeSlot = \App\Services\Sis\Slots\Slots::find($slotTabs, $tab);

        return Inertia::render('Sis/Students/Show', [
            'student' => [
                'id' => $student->id,
                'studentNo' => $student->student_no,
                'name' => $student->fullName(),
                'nameAr' => trim(($student->first_name_ar ?? '').' '.($student->last_name_ar ?? '')) ?: null,
                'preferredName' => $student->preferred_name,
                'dob' => $student->date_of_birth?->toDateString(),
                'gender' => $student->gender,
                'nationality' => $student->nationality,
                'idType' => $student->id_type,
                'idMasked' => $student->national_id ? '…'.substr($student->national_id, -4) : null,
                'status' => $student->sis_status,
                'family' => $student->family?->name,
                'guardians' => $student->guardians->map(fn ($g) => [
                    'id' => $g->id, 'name' => $g->name, 'relationship' => $g->pivot->relationship,
                    'phone' => $g->phone, 'canView' => (bool) $g->pivot->can_view, 'canPickup' => (bool) $g->pivot->can_pickup,
                    'isEmergency' => (bool) $g->pivot->is_emergency, 'restricted' => (bool) $g->pivot->restricted,
                    'priority' => (int) $g->pivot->priority,
                ])->values(),
                'campus' => $current?->campus?->name,
                'grade' => $current?->grade?->name,
                'year' => $current?->academicYear?->name,
                'section' => $placement?->section?->name,
                'sectionId' => $placement?->section_id,
                'homeroomTeacher' => $homeroom?->user?->name,
                'photoUrl' => StudentProfile::photoUrl($student),
                'alerts' => \App\Services\Sis\Safety::headerAlerts($user, $student),
            ],
            'tabs' => [
                ['key' => 'overview', 'label' => __('sis_students.tab_overview'), 'group' => 'record'],
                ['key' => 'history', 'label' => __('sis_students.tab_history'), 'count' => $enrollments->count(), 'group' => 'record'],
            ],
            'slotTabs' => collect(\App\Services\Sis\Slots\Slots::describe($slotTabs))
                ->map(fn (array $t) => $t + ['group' => self::TAB_GROUPS[$t['key']] ?? 'record'])->values()->all(),
            'tabGroups' => collect(['record', 'learning', 'care', 'finance'])
                ->map(fn (string $g) => ['key' => $g, 'label' => __('sis_students.tab_group_'.$g)])->all(),
            'slotData' => $activeSlot?->props($user, $student),
            'tab' => $tab,
            'overview' => $tab === 'overview' ? [
                'currentEnrollmentStatus' => $current?->status,
            ] : null,
            'history' => $tab === 'history' ? [
                'enrollments' => $enrollments->map(fn (Enrollment $e) => [
                    'id' => $e->id, 'year' => $e->academicYear?->name, 'grade' => $e->grade?->name, 'campus' => $e->campus?->name,
                    'startsOn' => $e->starts_on?->toDateString(), 'endsOn' => $e->ends_on?->toDateString(), 'status' => $e->status,
                    'source' => $e->source, 'applicationRef' => $e->application?->ref_no,
                ])->values(),
                'placements' => SectionPlacement::with('section:id,name')->where('student_id', $student->id)->orderByDesc('starts_on')->get()
                    ->map(fn (SectionPlacement $p) => [
                        'id' => $p->id, 'section' => $p->section?->name, 'startsOn' => $p->starts_on->toDateString(),
                        'endsOn' => $p->ends_on?->toDateString(),
                    ])->values(),
            ] : null,
            'can' => ['edit' => $canEdit, 'place' => $canEdit],
            'sections' => $sections,
            'placeFrom' => ($current?->starts_on ? Carbon::today()->max($current->starts_on) : Carbon::today())->toDateString(),
        ]);
    }

    public function place(Request $request)
    {
        $this->must('sis_students.edit');
        $user = auth('web')->user();
        $student = Student::findOrFail($request->route('student'));
        if (! SisPolicy::canSeeStudent($user, $student)) {
            abort(404);
        }

        $data = $request->validate([
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->where('school_id', Tenant::id())],
            'starts_on' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:300'],
        ]);

        try {
            Students::place($student, Section::findOrFail($data['section_id']), Carbon::parse($data['starts_on']), $user, $data['reason'] ?? null);
        } catch (SisRuleException $e) {
            return back()->withErrors(['section_id' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_students.flash_placed'));
    }
}
