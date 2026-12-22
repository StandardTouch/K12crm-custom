<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\Course;
use App\Models\Sis\CoursePrerequisite;
use App\Models\Sis\GradingPeriod;
use App\Models\Sis\GraduationRequirement;
use App\Models\Sis\Intervention;
use App\Models\Sis\SubjectChoice;
use App\Models\Sis\SubjectWindow;
use App\Models\Sis\SubjectWindowOption;
use App\Models\Student;
use App\Services\Sis\Progression;
use App\Services\Sis\Sis;
use App\Services\Sis\SisAudit;
use App\Services\Sis\SisPolicy;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** SIS > Progression: subject windows, prerequisites, graduation requirements and a student's progress. */
class ProgressionController extends Controller
{
    public function index(Request $request)
    {
        $this->must('sis_grades.view');
        Sis::assertEnabled();
        $user = auth('web')->user();
        $year = Sis::currentYear();

        $ids = SisPolicy::visibleStudentIds($user);
        $students = Student::query()->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->orderBy('first_name')->limit(200)->get(['id', 'first_name', 'last_name', 'student_no']);
        $student = $students->firstWhere('id', (int) $request->query('student'));

        $windows = $year ? SubjectWindow::with('options.course.subject:id,name_en,name_ar')->where('academic_year_id', $year->id)->orderBy('opens_on')->get() : collect();
        $subjects = Course::with('subject:id,name_en,name_ar')->orderBy('id')->get()->map(fn (Course $c) => [
            'id' => $c->id, 'name' => $c->subject?->displayName() ?? ('#'.$c->id), 'credits' => $c->credits,
        ])->values();

        return Inertia::render('Sis/Progression/Index', [
            'students' => $students->map(fn (Student $s) => ['id' => $s->id, 'name' => $s->fullName(), 'studentNo' => $s->student_no])->values(),
            'selected' => $student ? ['id' => $student->id, 'name' => $student->fullName()] : null,
            'windows' => $windows->map(fn (SubjectWindow $w) => [
                'id' => $w->id, 'name' => $w->name, 'audience' => $w->audience,
                'opensOn' => $w->opens_on->toDateString(), 'closesOn' => $w->closes_on->toDateString(),
                'open' => $w->opens_on->lte(now()) && $w->closes_on->gte(now()),
                'options' => $w->options->map(fn (SubjectWindowOption $o) => [
                    'courseId' => $o->course_id, 'name' => $o->course?->subject?->displayName(), 'capacity' => $o->capacity,
                    'chosen' => SubjectChoice::where('window_id', $w->id)->where('course_id', $o->course_id)->where('status', 'chosen')->count(),
                ])->values(),
            ])->values(),
            'subjects' => $subjects,
            'curricula' => \App\Models\Curriculum::orderBy('name_en')->get(['id', 'name_en'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name_en])->values(),
            'requirements' => GraduationRequirement::with('subject:id,name_en,name_ar')->orderBy('area')->get()->map(fn ($r) => [
                'id' => $r->id, 'area' => $r->area, 'subject' => $r->subject?->displayName(), 'credits' => (float) $r->credits_required,
                'curriculumId' => $r->curriculum_id,
            ])->values(),
            'years' => $year ? [['id' => $year->id, 'name' => $year->name]] : [],
            'progress' => $student ? [
                'eligibility' => Progression::eligibility($student),
                'history' => Progression::history($student),
                'interventions' => Intervention::with('owner:id,name', 'subject:id,name_en,name_ar')->where('student_id', $student->id)->orderByDesc('starts_on')->get()
                    ->map(fn (Intervention $i) => [
                        'id' => $i->id, 'title' => $i->title, 'plan' => $i->plan, 'status' => $i->status, 'outcome' => $i->outcome,
                        'owner' => $i->owner?->name, 'subject' => $i->subject?->displayName(),
                        'startsOn' => $i->starts_on?->toDateString(), 'endsOn' => $i->ends_on?->toDateString(),
                    ])->values(),
                'choices' => SubjectChoice::with('course.subject:id,name_en,name_ar', 'window:id,name')->where('student_id', $student->id)->get()
                    ->map(fn (SubjectChoice $c) => ['id' => $c->id, 'window' => $c->window?->name, 'subject' => $c->course?->subject?->displayName(), 'status' => $c->status])->values(),
            ] : null,
            'prerequisites' => CoursePrerequisite::with('course.subject:id,name_en,name_ar', 'requires.subject:id,name_en,name_ar')->orderBy('id')->get()
                ->map(fn (CoursePrerequisite $p) => [
                    'id' => $p->id, 'course' => $p->course?->subject?->displayName(), 'requires' => $p->requires?->subject?->displayName(),
                    'minPercent' => (float) $p->min_percent,
                ])->values(),
            'periods' => $year ? GradingPeriod::whereHas('term', fn ($q) => $q->where('academic_year_id', $year->id))->orderBy('starts_on')->get(['id', 'name'])
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values() : [],
            'can' => [
                'manage' => (bool) $user->can('sis_progression.manage'),
                'targets' => (bool) $user->can('sis_grades.enter'),
                'interventions' => (bool) ($user->can('sis_support.edit') || $user->can('sis_grades.correct')),
            ],
        ]);
    }

    public function storeWindow(Request $request)
    {
        $this->must('sis_progression.manage');
        $t = Tenant::id();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'grade_id' => ['nullable', 'integer', Rule::exists('grades', 'id')->where('school_id', $t)],
            'audience' => ['required', Rule::in(SubjectWindow::AUDIENCES)],
            'opens_on' => ['required', 'date'],
            'closes_on' => ['required', 'date', 'after_or_equal:opens_on'],
            'options' => ['required', 'array', 'min:1', 'max:60'],
            'options.*.course_id' => ['required', 'integer', 'distinct', Rule::exists('sis_courses', 'id')->where('school_id', $t)],
            'options.*.capacity' => ['nullable', 'integer', 'min:1', 'max:999'],
        ]);
        $year = Sis::currentYear();
        abort_unless($year, 422, __('sis_progression.error_no_year'));

        $by = auth('web')->user();
        $window = DB::transaction(function () use ($data, $year, $t, $by) {
            $window = SubjectWindow::create([
                'school_id' => $t, 'academic_year_id' => $year->id, 'name' => $data['name'],
                'grade_id' => $data['grade_id'] ?? null, 'audience' => $data['audience'],
                'opens_on' => $data['opens_on'], 'closes_on' => $data['closes_on'],
            ]);
            foreach ($data['options'] as $option) {
                SubjectWindowOption::create([
                    'school_id' => $t, 'window_id' => $window->id, 'course_id' => $option['course_id'], 'capacity' => $option['capacity'] ?? null,
                ]);
            }
            SisAudit::record('progression.window.create', $window, null, $window->load('options')->toArray(), 'ui', $by);

            return $window;
        });

        return $this->ok(__('sis_progression.window_saved'));
    }

    public function storeRequirement(Request $request)
    {
        $this->must('sis_progression.manage');
        $t = Tenant::id();
        $data = $request->validate([
            'area' => ['required', 'string', 'max:60'],
            'subject_id' => ['nullable', 'integer', Rule::exists('sis_subjects', 'id')->where('school_id', $t)],
            'curriculum_id' => ['nullable', 'integer', Rule::exists('curricula', 'id')->where('school_id', $t)],
            'credits_required' => ['required', 'numeric', 'min:0', 'max:999'],
        ]);
        $req = GraduationRequirement::create($data + ['school_id' => $t]);
        SisAudit::record('progression.requirement.create', $req, null, $req->toArray(), 'ui', auth('web')->user());

        return $this->ok(__('sis_progression.requirement_saved'));
    }

    public function storePrerequisite(Request $request)
    {
        $this->must('sis_progression.manage');
        $t = Tenant::id();
        $data = $request->validate([
            'course_id' => ['required', 'integer', Rule::exists('sis_courses', 'id')->where('school_id', $t)],
            'requires_course_id' => ['required', 'integer', 'different:course_id', Rule::exists('sis_courses', 'id')->where('school_id', $t)],
            'min_percent' => ['required', 'numeric', 'between:0,100'],
        ]);
        $old = CoursePrerequisite::where('course_id', $data['course_id'])->where('requires_course_id', $data['requires_course_id'])->first()?->toArray();
        $pre = CoursePrerequisite::updateOrCreate(
            ['course_id' => $data['course_id'], 'requires_course_id' => $data['requires_course_id']],
            ['school_id' => $t, 'min_percent' => $data['min_percent']],
        );
        SisAudit::record('progression.prerequisite.save', $pre, $old, $pre->toArray(), 'ui', auth('web')->user());

        return $this->ok(__('sis_progression.prerequisite_saved'));
    }

    public function destroyWindow(Request $request)
    {
        $this->must('sis_progression.manage');
        $window = SubjectWindow::findOrFail($request->route('window'));
        if (SubjectChoice::where('window_id', $window->id)->exists()) {
            return back()->withErrors(['window' => __('sis_progression.error_window_has_choices')]);
        }
        $by = auth('web')->user();
        DB::transaction(function () use ($window, $by) {
            SisAudit::record('progression.window.delete', $window, $window->load('options')->toArray(), null, 'ui', $by);
            SubjectWindowOption::where('window_id', $window->id)->delete();
            $window->delete();
        });

        return $this->ok(__('sis_progression.window_deleted'));
    }

    public function destroyRequirement(Request $request)
    {
        $this->must('sis_progression.manage');
        $req = GraduationRequirement::findOrFail($request->route('requirement'));
        SisAudit::record('progression.requirement.delete', $req, $req->toArray(), null, 'ui', auth('web')->user());
        $req->delete();

        return $this->ok(__('sis_progression.requirement_deleted'));
    }

    public function destroyPrerequisite(Request $request)
    {
        $this->must('sis_progression.manage');
        $pre = CoursePrerequisite::findOrFail($request->route('prerequisite'));
        SisAudit::record('progression.prerequisite.delete', $pre, $pre->toArray(), null, 'ui', auth('web')->user());
        $pre->delete();

        return $this->ok(__('sis_progression.prerequisite_deleted'));
    }

    public function storeChoice(Request $request)
    {
        $this->mustAny(['sis_progression.manage', 'sis_registrar.edit']);
        $data = $request->validate([
            'window_id' => ['required', 'integer'],
            'student_id' => ['required', 'integer'],
            'course_id' => ['required', 'integer'],
        ]);
        $student = $this->visibleStudent((int) $data['student_id']);
        Progression::choose(SubjectWindow::findOrFail($data['window_id']), $student, Course::findOrFail($data['course_id']), ['user' => auth('web')->user()]);

        return $this->ok(__('sis_progression.choice_saved'));
    }

    public function storeTarget(Request $request)
    {
        $this->must('sis_grades.enter');
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'subject_id' => ['required', 'integer'],
            'grading_period_id' => ['nullable', 'integer'],
            'target_percent' => ['required', 'numeric', 'between:0,100'],
        ]);
        Progression::setTarget($this->visibleStudent((int) $data['student_id']), (int) $data['subject_id'], (float) $data['target_percent'], $data['grading_period_id'] ?? null, auth('web')->user());

        return $this->ok(__('sis_progression.target_saved'));
    }

    public function storeIntervention(Request $request)
    {
        $this->mustAny(['sis_support.edit', 'sis_grades.correct']);
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'subject_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:120'],
            'plan' => ['nullable', 'string', 'max:2000'],
            'owner_user_id' => ['nullable', 'integer'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);
        Progression::openIntervention($this->visibleStudent((int) $data['student_id']), $data, auth('web')->user());

        return $this->ok(__('sis_progression.intervention_saved'));
    }

    public function updateIntervention(Request $request)
    {
        $this->mustAny(['sis_support.edit', 'sis_grades.correct']);
        $intervention = Intervention::findOrFail($request->route('intervention'));
        $this->visibleStudent($intervention->student_id);
        $data = $request->validate([
            'status' => ['required', Rule::in(Intervention::STATUSES)],
            'outcome' => ['nullable', 'string', 'max:2000'],
            'ends_on' => ['nullable', 'date'],
        ]);
        Progression::updateIntervention($intervention, $data, auth('web')->user());

        return $this->ok(__('sis_progression.intervention_updated'));
    }

    private function visibleStudent(int $id): Student
    {
        $student = Student::findOrFail($id);
        if (! SisPolicy::canSeeStudent(auth('web')->user(), $student)) {
            abort(404);
        }

        return $student;
    }
}
