<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\Curriculum;
use App\Models\Grade;
use App\Models\Section;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\Course;
use App\Models\Sis\Room;
use App\Models\Sis\StaffAssignment;
use App\Models\Sis\Subject;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\Sis;
use App\Services\Sis\Structure;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** SIS > Setup > Structure: subjects, courses, rooms, class groups (with members) and staff assignments. */
class StructureController extends Controller
{
    private const TABS = ['subjects', 'courses', 'rooms', 'groups', 'teachers'];

    public function index(Request $request)
    {
        $this->must('sis_setup.view');
        Sis::assertEnabled();
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'subjects';
        $year = Sis::currentYear() ?? \App\Models\Sis\AcademicYear::orderByDesc('starts_on')->first();
        $canEdit = (bool) auth('web')->user()?->can('sis_setup.edit');

        $payload = [
            'tab' => $tab,
            'tabs' => self::TABS,
            'canEdit' => $canEdit,
            'year' => $year ? ['id' => $year->id, 'name' => $year->name] : null,
            'campuses' => Campus::orderBy('name')->get(['id', 'name'])->all(),
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name'])->all(),
            'curricula' => Curriculum::orderBy('name_en')->get(['id', 'name_en'])->map(fn (Curriculum $c) => ['id' => $c->id, 'name' => $c->name_en])->values(),
            'subjects' => $this->subjects(),
            'headOptions' => Structure::staffOptions()->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values(),
        ];

        if ($tab === 'courses') {
            $payload['courses'] = $this->courses();
        } elseif ($tab === 'rooms') {
            $payload['rooms'] = Room::with('campus:id,name')->orderBy('name')->get()->map(fn (Room $r) => [
                'id' => $r->id, 'name' => $r->name, 'campus_id' => $r->campus_id, 'campus' => $r->campus?->name, 'capacity' => $r->capacity,
            ])->values();
        } elseif ($tab === 'groups') {
            $payload += $this->groupsPayload($request, $year);
        } elseif ($tab === 'teachers') {
            $payload['staff'] = $this->staffPayload();
        }

        return Inertia::render('Sis/Setup/Structure', $payload);
    }

    public function storeSubject(Request $request)
    {
        $this->must('sis_setup.edit');
        Structure::saveSubject($this->subjectData($request));

        return $this->ok(__('sis_structure.saved'));
    }

    public function updateSubject(Request $request)
    {
        $this->must('sis_setup.edit');
        Structure::saveSubject($this->subjectData($request), Subject::findOrFail($request->route('subject')));

        return $this->ok(__('sis_structure.saved'));
    }

    public function storeCourse(Request $request)
    {
        $this->must('sis_setup.edit');
        Structure::saveCourse($this->courseData($request));

        return $this->ok(__('sis_structure.saved'));
    }

    public function updateCourse(Request $request)
    {
        $this->must('sis_setup.edit');
        Structure::saveCourse($this->courseData($request), Course::findOrFail($request->route('course')));

        return $this->ok(__('sis_structure.saved'));
    }

    public function storeRoom(Request $request)
    {
        $this->must('sis_setup.edit');
        Structure::saveRoom($this->roomData($request));

        return $this->ok(__('sis_structure.saved'));
    }

    public function updateRoom(Request $request)
    {
        $this->must('sis_setup.edit');
        Structure::saveRoom($this->roomData($request), Room::findOrFail($request->route('room')));

        return $this->ok(__('sis_structure.saved'));
    }

    public function storeClassGroup(Request $request)
    {
        $this->must('sis_setup.edit');
        Structure::saveClassGroup($this->groupData($request));

        return $this->ok(__('sis_structure.saved'));
    }

    public function updateClassGroup(Request $request)
    {
        $this->must('sis_setup.edit');
        Structure::saveClassGroup($this->groupData($request), ClassGroup::findOrFail($request->route('group')));

        return $this->ok(__('sis_structure.saved'));
    }

    public function addMembers(Request $request)
    {
        $this->must('sis_setup.edit');
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1', 'max:500'],
            'student_ids.*' => ['integer'],
            'starts_on' => ['required', 'date'],
        ]);
        $added = Structure::addMembers(ClassGroup::findOrFail($request->route('group')), $data['student_ids'], Carbon::parse($data['starts_on']), auth('web')->user());

        return $this->ok(__('sis_structure.members_added', ['count' => $added]));
    }

    public function addFromSection(Request $request)
    {
        $this->must('sis_setup.edit');
        $data = $request->validate([
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->where('school_id', Tenant::id())],
            'starts_on' => ['required', 'date'],
        ]);
        $added = Structure::addFromSection(
            ClassGroup::findOrFail($request->route('group')), Section::findOrFail($data['section_id']), Carbon::parse($data['starts_on']), auth('web')->user()
        );

        return $this->ok(__('sis_structure.members_added', ['count' => $added]));
    }

    public function endMember(Request $request)
    {
        $this->must('sis_setup.edit');
        $data = $request->validate(['ends_on' => ['required', 'date']]);
        Structure::endMember(ClassGroupMember::findOrFail($request->route('member')), Carbon::parse($data['ends_on']), auth('web')->user());

        return $this->ok(__('sis_structure.member_ended'));
    }

    public function assign(Request $request)
    {
        $this->must('sis_setup.edit');
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::in(Structure::staffOptions()->pluck('id')->all())],
            'role' => ['required', Rule::in(Structure::GROUP_ROLES)],
            'starts_on' => ['required', 'date'],
            'replaces_id' => ['nullable', 'integer'],
        ]);
        $replaces = $data['replaces_id'] ? StaffAssignment::findOrFail($data['replaces_id']) : null;
        Structure::assignToGroup(
            ClassGroup::findOrFail($request->route('group')), User::findOrFail($data['user_id']), $data['role'],
            Carbon::parse($data['starts_on']), $replaces, auth('web')->user()
        );

        return $this->ok(__('sis_structure.assigned'));
    }

    public function endAssignment(Request $request)
    {
        $this->must('sis_setup.edit');
        $data = $request->validate(['ends_on' => ['required', 'date']]);
        Structure::endAssignment(StaffAssignment::findOrFail($request->route('assignment')), Carbon::parse($data['ends_on']), auth('web')->user());

        return $this->ok(__('sis_structure.assignment_ended'));
    }

    public function staffCampuses(Request $request)
    {
        $this->must('sis_setup.edit');
        $data = $request->validate([
            'campus_ids' => ['present', 'array'],
            'campus_ids.*' => ['integer', Rule::exists('campuses', 'id')->where('school_id', Tenant::id())],
        ]);
        Structure::setCampuses(Tenant::school()->users()->whereKey((int) $request->route('user'))->firstOrFail(), $data['campus_ids'], auth('web')->user());

        return $this->ok(__('sis_structure.campuses_saved'));
    }

    private function subjects()
    {
        return Subject::withCount('courses')->orderBy('code')->get()->map(fn (Subject $s) => [
            'id' => $s->id, 'code' => $s->code, 'name_en' => $s->name_en, 'name_ar' => $s->name_ar,
            'is_core' => $s->is_core, 'head_user_id' => $s->head_user_id, 'courses' => $s->courses_count,
        ])->values();
    }

    private function courses()
    {
        return Course::with(['subject:id,code,name_en,name_ar', 'grade:id,name'])->orderBy('grade_id')->get()->map(fn (Course $c) => [
            'id' => $c->id, 'subject_id' => $c->subject_id, 'subject' => $c->subject?->displayName(), 'grade_id' => $c->grade_id,
            'grade' => $c->grade?->name, 'curriculum_id' => $c->curriculum_id, 'credits' => $c->credits,
            'is_mandatory' => $c->is_mandatory, 'is_elective' => $c->is_elective,
        ])->values();
    }

    /** Class groups of the year, and the selected group with its members, candidates and assignments. */
    private function groupsPayload(Request $request, ?\App\Models\Sis\AcademicYear $year): array
    {
        $groups = ClassGroup::with(['course.subject:id,name_en,name_ar', 'section:id,name', 'campus:id,name'])
            ->withCount(['members as members_count' => fn ($q) => $q->onDate(Carbon::today()->toDateString())])
            ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))
            ->orderBy('name')->get()->map(fn (ClassGroup $g) => [
                'id' => $g->id, 'name' => $g->name, 'code' => $g->code, 'subject' => $g->course?->subject?->displayName(),
                'section' => $g->section?->name, 'campus' => $g->campus?->name, 'campus_id' => $g->campus_id,
                'members' => $g->members_count, 'course_id' => $g->course_id,
            ])->values();

        $detail = null;
        if ($request->query('group')) {
            $group = ClassGroup::with('course.subject:id,name_en,name_ar')->find($request->query('group'));
            if ($group) {
                $detail = $this->groupDetail($group, (string) $request->query('q', ''));
            }
        }

        return [
            'groups' => $groups,
            'group' => $detail,
            'sections' => $year ? Section::where('academic_year_id', $year->id)->orderBy('name')->get(['id', 'name', 'campus_id', 'grade_id'])->map(fn ($s) => [
                'id' => $s->id, 'name' => $s->name, 'campus_id' => $s->campus_id, 'grade_id' => $s->grade_id,
            ])->values() : [],
            'courseOptions' => $this->courses(),
            'staffOptions' => Structure::staffOptions()->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values(),
        ];
    }

    private function groupDetail(ClassGroup $group, string $q): array
    {
        $today = Carbon::today()->toDateString();
        $members = ClassGroupMember::with('student:id,first_name,last_name,student_no')
            ->where('class_group_id', $group->id)->onDate($today)->get()
            ->map(fn (ClassGroupMember $m) => [
                'id' => $m->id, 'student_id' => $m->student_id, 'name' => $m->student?->fullName(),
                'student_no' => $m->student?->student_no, 'starts_on' => $m->starts_on->toDateString(),
            ])->values();

        $candidates = $q === '' ? collect() : Student::query()
            ->where(fn ($w) => $w->where('first_name', 'like', "%{$q}%")->orWhere('last_name', 'like', "%{$q}%")->orWhere('student_no', 'like', "%{$q}%"))
            ->whereNotIn('id', $members->pluck('student_id'))
            ->orderBy('first_name')->limit(50)->get(['id', 'first_name', 'last_name', 'student_no'])
            ->map(fn (Student $s) => ['id' => $s->id, 'name' => $s->fullName(), 'student_no' => $s->student_no]);

        $assignments = StaffAssignment::with('user:id,name')->where('class_group_id', $group->id)->orderByDesc('starts_on')->get()
            ->map(fn (StaffAssignment $a) => [
                'id' => $a->id, 'user' => $a->user?->name, 'role' => $a->role, 'starts_on' => $a->starts_on->toDateString(),
                'ends_on' => $a->ends_on?->toDateString(), 'active' => $a->ends_on === null || $a->ends_on->toDateString() >= $today,
                'replaced_by' => $a->replaced_by,
            ])->values();

        return [
            'id' => $group->id, 'name' => $group->name, 'course' => $group->course?->subject?->displayName(),
            'members' => $members, 'candidates' => $candidates, 'assignments' => $assignments,
            'query' => $q,
        ];
    }

    private function staffPayload()
    {
        return Structure::staffOptions()->map(fn (User $u) => [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email,
            'campus_ids' => \App\Models\Sis\CampusUser::where('user_id', $u->id)->pluck('campus_id')->map(fn ($id) => (int) $id)->values(),
        ])->values();
    }

    private function subjectData(Request $request): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:20'],
            'name_en' => ['required', 'string', 'max:120'],
            'name_ar' => ['nullable', 'string', 'max:120'],
            'is_core' => ['boolean'],
            'head_user_id' => ['nullable', 'integer', Rule::in(Structure::staffOptions()->pluck('id')->all())],
        ]);
    }

    private function courseData(Request $request): array
    {
        $tenant = Tenant::id();

        return $request->validate([
            'subject_id' => ['required', 'integer', Rule::exists('sis_subjects', 'id')->where('school_id', $tenant)],
            'grade_id' => ['required', 'integer', Rule::exists('grades', 'id')->where('school_id', $tenant)],
            'curriculum_id' => ['nullable', 'integer', Rule::exists('curricula', 'id')->where('school_id', $tenant)],
            'credits' => ['nullable', 'numeric', 'between:0,99'],
            'is_mandatory' => ['boolean'],
            'is_elective' => ['boolean'],
        ]);
    }

    private function roomData(Request $request): array
    {
        return $request->validate([
            'campus_id' => ['required', 'integer', Rule::exists('campuses', 'id')->where('school_id', Tenant::id())],
            'name' => ['required', 'string', 'max:60'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:999'],
        ]);
    }

    private function groupData(Request $request): array
    {
        $tenant = Tenant::id();

        return $request->validate([
            'course_id' => ['required', 'integer', Rule::exists('sis_courses', 'id')->where('school_id', $tenant)],
            'section_id' => ['nullable', 'integer', Rule::exists('sections', 'id')->where('school_id', $tenant)],
            'academic_year_id' => ['required', 'integer', Rule::exists('sis_academic_years', 'id')->where('school_id', $tenant)],
            'campus_id' => ['required', 'integer', Rule::exists('campuses', 'id')->where('school_id', $tenant)],
            'name' => ['required', 'string', 'max:80'],
            'code' => ['nullable', 'string', 'max:30'],
        ]);
    }
}
