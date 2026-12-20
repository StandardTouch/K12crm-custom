<?php

namespace App\Services\Sis;

use App\Models\Guardian;
use App\Models\Sis\Course;
use App\Models\Sis\CoursePrerequisite;
use App\Models\Sis\Enrollment;
use App\Models\Sis\GraduationRequirement;
use App\Models\Sis\Intervention;
use App\Models\Sis\StudentTarget;
use App\Models\Sis\SubjectChoice;
use App\Models\Sis\SubjectWindow;
use App\Models\Sis\SubjectWindowOption;
use App\Models\Sis\TermResult;
use App\Models\Student;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Progression: subject choice windows (with prerequisites and capacity), graduation requirements and their check per
 * student, targets, interventions, and the progress history used by the student tab.
 *
 * A course counts as passed when the student's best term mark in it reaches the pass mark (50 unless the course
 * prerequisite says otherwise). Credits come from the course.
 */
class Progression
{
    public const PASS = 50;

    /** Windows open on a date, for the current academic year, optionally for one grade. */
    public static function openWindows(?Carbon $on = null, ?int $gradeId = null)
    {
        Sis::assertEnabled();
        $year = Sis::currentYear();
        if (! $year) {
            return collect();
        }

        return SubjectWindow::with('options.course.subject:id,name_en,name_ar')
            ->where('academic_year_id', $year->id)
            ->openOn(($on ?? Carbon::today())->toDateString())
            ->when($gradeId, fn ($q) => $q->where(fn ($w) => $w->whereNull('grade_id')->orWhere('grade_id', $gradeId)))
            ->orderBy('closes_on')->get();
    }

    /**
     * Records a choice. Refused outside the window, when the audience does not include the chooser, when the course
     * is not on offer, when the student is not in that grade, or when a prerequisite is missing. Over capacity it
     * waitlists instead of refusing.
     *
     * @param  array{user?: ?User, guardian?: ?Guardian}  $by
     */
    public static function choose(SubjectWindow $window, Student $student, Course $course, array $by = [], ?Carbon $on = null): SubjectChoice
    {
        Sis::assertEnabled();
        $on ??= Carbon::today();
        $guardian = $by['guardian'] ?? null;
        $user = $by['user'] ?? null;

        if (! $window->opens_on->lte($on) || ! $window->closes_on->gte($on)) {
            throw ValidationException::withMessages(['window' => __('sis_progression.error_closed')]);
        }
        if ($guardian && ! in_array($window->audience, ['parents', 'both'], true)) {
            throw ValidationException::withMessages(['window' => __('sis_progression.error_audience')]);
        }
        $option = SubjectWindowOption::where('window_id', $window->id)->where('course_id', $course->id)->first();
        if (! $option) {
            throw ValidationException::withMessages(['course' => __('sis_progression.error_not_offered')]);
        }
        $gradeId = self::gradeIdFor($student);
        if ($window->grade_id && $gradeId !== (int) $window->grade_id) {
            throw ValidationException::withMessages(['window' => __('sis_progression.error_grade')]);
        }
        $missing = self::missingPrerequisites($course, $student);
        if ($missing !== []) {
            throw ValidationException::withMessages(['course' => __('sis_progression.error_prerequisite', ['subjects' => implode(', ', $missing)])]);
        }

        return DB::transaction(function () use ($window, $student, $course, $option, $user, $guardian) {
            $taken = SubjectChoice::where('window_id', $window->id)->where('course_id', $course->id)
                ->where('status', 'chosen')->where('student_id', '!=', $student->id)->lockForUpdate()->count();
            $status = $option->capacity !== null && $taken >= $option->capacity ? 'waitlisted' : 'chosen';

            $choice = SubjectChoice::updateOrCreate(
                ['window_id' => $window->id, 'student_id' => $student->id, 'course_id' => $course->id],
                [
                    'school_id' => Tenant::id(), 'status' => $status, 'chosen_at' => now(),
                    'chosen_by_user_id' => $user?->id, 'chosen_by_guardian_id' => $guardian?->id,
                ],
            );
            SisAudit::record('sis.progression.choice', $choice, null, $choice->toArray(), $guardian ? 'parent' : 'ui', $user);

            return $choice;
        });
    }

    /** Course names this student has not yet passed that the course requires. Empty when all are met. */
    public static function missingPrerequisites(Course $course, Student $student): array
    {
        $names = [];
        foreach (CoursePrerequisite::with('requires.subject:id,name_en')->where('course_id', $course->id)->get() as $req) {
            $best = self::bestPercent($student, $req->requires_course_id);
            if ($best === null || $best < (float) $req->min_percent) {
                $names[] = $req->requires?->subject?->name_en ?? (string) $req->requires_course_id;
            }
        }

        return $names;
    }

    /**
     * Each requirement for the student's curriculum with credits earned, and whether it is met. A requirement with no
     * curriculum applies to everyone.
     *
     * @return list<array{id: int, area: string, required: float, earned: float, met: bool}>
     */
    public static function eligibility(Student $student): array
    {
        Sis::assertEnabled();
        $curriculumId = self::currentCurriculumId($student);
        $requirements = GraduationRequirement::where(fn ($q) => $q->whereNull('curriculum_id')
            ->when($curriculumId, fn ($w) => $w->orWhere('curriculum_id', $curriculumId)))->orderBy('area')->get();

        $passed = self::passedCourses($student);

        return $requirements->map(function (GraduationRequirement $r) use ($passed) {
            $earned = $passed->filter(fn ($c) => $r->subject_id === null || (int) $c->subject_id === (int) $r->subject_id)
                ->sum(fn ($c) => (float) $c->credits);

            return [
                'id' => $r->id, 'area' => $r->area, 'required' => (float) $r->credits_required,
                'earned' => round((float) $earned, 2), 'met' => $earned >= (float) $r->credits_required,
            ];
        })->values()->all();
    }

    /** A target for a subject (and optionally a grading period). Replaces the earlier target for the same pair. */
    public static function setTarget(Student $student, int $subjectId, float $percent, ?int $periodId, User $by): StudentTarget
    {
        Sis::assertEnabled();
        if ($percent < 0 || $percent > 100) {
            throw ValidationException::withMessages(['target' => __('sis_progression.error_target_range')]);
        }
        $target = StudentTarget::updateOrCreate(
            ['student_id' => $student->id, 'subject_id' => $subjectId, 'grading_period_id' => $periodId],
            ['school_id' => Tenant::id(), 'target_percent' => $percent, 'set_by' => $by->id],
        );
        SisAudit::record('sis.progression.target', $target, null, $target->toArray(), 'ui', $by);

        return $target;
    }

    public static function openIntervention(Student $student, array $data, User $by): Intervention
    {
        Sis::assertEnabled();
        $intervention = Intervention::create([
            'school_id' => Tenant::id(), 'student_id' => $student->id, 'subject_id' => $data['subject_id'] ?? null,
            'title' => $data['title'], 'plan' => $data['plan'] ?? null, 'owner_user_id' => $data['owner_user_id'] ?? $by->id,
            'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'] ?? null, 'status' => 'planned',
        ]);
        SisAudit::record('sis.progression.intervention', $intervention, null, $intervention->toArray(), 'ui', $by);

        return $intervention;
    }

    public static function updateIntervention(Intervention $intervention, array $data, User $by): Intervention
    {
        Sis::assertEnabled();
        $before = $intervention->toArray();
        if (($data['status'] ?? null) === 'done' && trim((string) ($data['outcome'] ?? '')) === '' && blank($intervention->outcome)) {
            throw ValidationException::withMessages(['outcome' => __('sis_progression.error_outcome')]);
        }
        $intervention->fill(array_intersect_key($data, array_flip(['title', 'plan', 'status', 'outcome', 'ends_on', 'owner_user_id'])))->save();
        SisAudit::record('sis.progression.intervention.update', $intervention, $before, $intervention->fresh()->toArray(), 'ui', $by);

        return $intervention->fresh();
    }

    /**
     * Progress history for the student: one column per grading period, one row per subject with the best mark
     * in that period. Feeds the progress tab chart.
     *
     * @return array{periods: list<array{id: int, name: string}>, subjects: list<array{subject: string, points: list<array{periodId: int, percent: ?float}>, target: ?float}>}
     */
    public static function history(Student $student): array
    {
        Sis::assertEnabled();
        $results = TermResult::with('period:id,name,starts_on', 'classGroup.course.subject:id,name_en')->where('student_id', $student->id)->get();
        $periods = $results->pluck('period')->filter()->unique('id')->sortBy('starts_on')->values();

        $subjects = $results->groupBy(fn (TermResult $r) => $r->classGroup?->course?->subject?->name_en ?? '-')
            ->map(function ($rows, $subject) use ($periods, $student) {
                $targetRow = StudentTarget::whereNull('grading_period_id')->where('student_id', $student->id)
                    ->whereIn('subject_id', $rows->map(fn ($r) => $r->classGroup?->course?->subject_id)->filter()->unique())->first();

                return [
                    'subject' => $subject,
                    'points' => $periods->map(fn ($p) => [
                        'periodId' => $p->id,
                        'percent' => $rows->where('grading_period_id', $p->id)->max('percent'),
                    ])->values()->all(),
                    'target' => $targetRow?->target_percent,
                ];
            })->values()->all();

        return [
            'periods' => $periods->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values()->all(),
            'subjects' => $subjects,
        ];
    }

    /** Best term mark a student has in any class group of a course, or null. */
    private static function bestPercent(Student $student, int $courseId): ?float
    {
        $best = TermResult::join('sis_class_groups', 'sis_class_groups.id', '=', 'sis_term_results.class_group_id')
            ->where('sis_term_results.student_id', $student->id)
            ->where('sis_class_groups.course_id', $courseId)
            ->max('sis_term_results.percent');

        return $best === null ? null : (float) $best;
    }

    /** Courses with credits the student has passed, each once, with its subject id. */
    private static function passedCourses(Student $student)
    {
        return TermResult::with('classGroup.course:id,subject_id,credits')
            ->where('student_id', $student->id)->whereNotNull('percent')->get()
            ->filter(fn (TermResult $r) => $r->classGroup?->course !== null)
            ->groupBy(fn (TermResult $r) => $r->classGroup->course->id)
            ->map(function ($rows) {
                $course = $rows->first()->classGroup->course;
                $best = $rows->max('percent');

                return (object) [
                    'course_id' => $course->id,
                    'subject_id' => $course->subject_id,
                    'credits' => (float) ($course->credits ?? 0),
                    'passed' => $best >= self::PASS,
                ];
            })
            ->filter(fn ($c) => $c->passed)
            ->values();
    }

    /** The grade of the student's active enrolment, or null. */
    public static function gradeIdFor(Student $student): ?int
    {
        return Enrollment::where('student_id', $student->id)->where('status', 'active')->value('grade_id');
    }

    private static function currentCurriculumId(Student $student): ?int
    {
        $gradeId = self::gradeIdFor($student);

        return $gradeId ? \App\Models\Grade::where('id', $gradeId)->value('curriculum_id') : null;
    }
}
