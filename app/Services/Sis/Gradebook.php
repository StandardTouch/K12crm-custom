<?php

namespace App\Services\Sis;

use App\Models\Sis\Assessment;
use App\Models\Sis\AssessmentScore;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\GradingPeriod;
use App\Models\Sis\GradingScheme;
use App\Models\Sis\PeriodLock;
use App\Models\Sis\ScoreChange;
use App\Models\Sis\ScoreCorrection;
use App\Models\Sis\StaffAssignment;
use App\Models\Sis\TermResult;
use App\Models\Student;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gradebook: assessments, scores, the weighted term mark, period locks and correction requests.
 *
 * Rules:
 *  - Only a scored value counts. Missing, exempt and excused are left out of the average. Absent is left out too,
 *    unless the school sets sis.absent_rule to "zero".
 *  - The term mark is the weighted average of the counted assessments: sum(weight x percent) / sum(weight) of
 *    the counted ones, so a left-out assessment does not drag the mark down.
 *  - compute() stores one term result per student and marks the grading scheme as in use (locked_at), so a later
 *    scheme edit makes a new version. rule_version records the scheme id, version and rule.
 *  - Once a period is locked for a class group, scores cannot change directly. A correction request is made
 *    instead and approved by someone with sis_grades.correct. Every change writes a score history row.
 *  - Teachers grade only the class groups they are assigned to on today's date (StaffAssignment). Heads of
 *    department (sis_grades.correct) also grade class groups of subjects they head. sis_grades.correct_all
 *    (school administrators) grades every group. Nobody decides their own correction request.
 */
class Gradebook
{
    /** Rubric levels go from 0 to this value. A rubric score is the average level as a share of the top level. */
    public const RUBRIC_TOP = 4;

    /** Class groups this user may grade, enter scores for, or see. */
    public static function canGrade(User $user, ClassGroup $classGroup): bool
    {
        if ($user->can('sis_grades.correct_all')) {
            return true;
        }
        if (StaffAssignment::where('user_id', $user->id)->where('class_group_id', $classGroup->id)
            ->onDate(Carbon::today()->toDateString())->exists()) {
            return true;
        }

        return $user->can('sis_grades.correct')
            && ClassGroup::whereKey($classGroup->id)->whereHas('course.subject', fn ($q) => $q->where('head_user_id', $user->id))->exists();
    }

    /** Class groups visible to the user in the current school, for the picker. */
    public static function classGroupsFor(User $user)
    {
        $query = ClassGroup::with('course:id,subject_id,curriculum_id', 'course.subject:id,name_en', 'section:id,name')
            ->orderBy('name');
        if (! $user->can('sis_grades.correct_all')) {
            $ids = StaffAssignment::where('user_id', $user->id)->onDate(Carbon::today()->toDateString())
                ->whereNotNull('class_group_id')->pluck('class_group_id');
            $query->where(fn ($q) => $q->whereIn('id', $ids)
                ->when($user->can('sis_grades.correct'), fn ($w) => $w->orWhereHas('course.subject', fn ($s) => $s->where('head_user_id', $user->id))));
        }

        return $query->get();
    }

    public static function isLocked(ClassGroup $classGroup, GradingPeriod $period): bool
    {
        return PeriodLock::where('grading_period_id', $period->id)
            ->where(fn ($q) => $q->where('class_group_id', $classGroup->id)->orWhereNull('class_group_id'))
            ->exists();
    }

    /** Lock a period for one class group, or for every class group in the school when $classGroup is null. */
    public static function lock(?ClassGroup $classGroup, GradingPeriod $period, ?User $by, ?string $reason = null): PeriodLock
    {
        Sis::assertEnabled();

        return DB::transaction(function () use ($classGroup, $period, $by, $reason) {
            $lock = PeriodLock::create([
                'school_id' => Tenant::id(), 'class_group_id' => $classGroup?->id, 'grading_period_id' => $period->id,
                'locked_by' => $by?->id, 'locked_at' => now(), 'reason' => $reason,
            ]);

            $groups = $classGroup
                ? collect([$classGroup])
                : ClassGroup::whereIn('id', Assessment::where('grading_period_id', $period->id)->select('class_group_id'))->get();
            foreach ($groups as $group) {
                self::compute($group, $period);
            }

            SisAudit::record('sis.grades.lock', $lock, null, $lock->toArray(), 'ui', $by);

            return $lock;
        });
    }

    /**
     * Removes the lock of a period for one class group, or every lock of the period (class group null).
     * Each removed lock is kept in the audit log with the reason.
     */
    public static function unlock(?ClassGroup $classGroup, GradingPeriod $period, User $by, string $reason): int
    {
        Sis::assertEnabled();

        return DB::transaction(function () use ($classGroup, $period, $by, $reason) {
            $all = PeriodLock::where('grading_period_id', $period->id)->lockForUpdate()->get();
            if ($classGroup && $all->contains(fn ($l) => $l->class_group_id === null)) {
                throw new SisRuleException(__('sis_gradebook.error_school_lock'));
            }
            $locks = $classGroup ? $all->where('class_group_id', $classGroup->id) : $all;
            if ($locks->isEmpty()) {
                throw new SisRuleException(__('sis_gradebook.error_unlock_none'));
            }
            foreach ($locks as $lock) {
                SisAudit::record('sis.grades.unlock', $lock, $lock->toArray(), ['reason' => $reason, 'unlocked_at' => now()->toDateTimeString()], 'ui', $by);
                $lock->delete();
            }

            return $locks->count();
        });
    }

    /** Creates an assessment for a class group and period. Refused once the period is locked. */
    public static function createAssessment(ClassGroup $classGroup, GradingPeriod $period, array $data, ?User $by = null): Assessment
    {
        Sis::assertEnabled();
        self::refuseIfLocked($classGroup, $period);

        $assessment = Assessment::create([
            'school_id' => Tenant::id(),
            'class_group_id' => $classGroup->id,
            'grading_period_id' => $period->id,
            'name' => $data['name'],
            'category' => $data['category'] ?? null,
            'weight' => $data['weight'] ?? 0,
            'max_score' => $data['max_score'] ?? 100,
            'due_on' => $data['due_on'] ?? null,
            'allow_over_max' => (bool) ($data['allow_over_max'] ?? false),
        ]);
        SisAudit::record('sis.grades.assessment.create', $assessment, null, $assessment->toArray(), 'ui', $by);

        return $assessment;
    }

    /** Changes name, category, weight, max score, due date or the over-max flag. Refused once the period is locked. */
    public static function updateAssessment(Assessment $assessment, array $data, ?User $by = null): Assessment
    {
        Sis::assertEnabled();
        self::refuseIfLocked($assessment->classGroup, $assessment->period);

        $before = $assessment->toArray();
        $assessment->fill(array_intersect_key($data, array_flip(['name', 'category', 'weight', 'max_score', 'due_on', 'allow_over_max'])))->save();
        SisAudit::record('sis.grades.assessment.update', $assessment, $before, $assessment->fresh()->toArray(), 'ui', $by);

        return $assessment->fresh();
    }

    /**
     * Saves a batch of score rows for one assessment. Each row: student_id, status, score (for scored), comment,
     * rubric (levels by criterion, used when the scheme is a rubric) and version (optional, must match the stored one).
     * Returns the number of rows that changed. Recomputes the term marks of the class group.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public static function saveScores(Assessment $assessment, array $rows, User $by, ?string $reason = null): int
    {
        Sis::assertEnabled();
        $classGroup = $assessment->classGroup;
        self::refuseIfLocked($classGroup, $assessment->period);

        $changed = DB::transaction(function () use ($assessment, $rows, $by, $reason, $classGroup) {
            $count = 0;
            foreach ($rows as $row) {
                if (self::applyRow($assessment, $classGroup, $row, $by, $reason)) {
                    $count++;
                }
            }

            return $count;
        });

        self::compute($classGroup, $assessment->period);

        return $changed;
    }

    /**
     * Imports scores from CSV. Header: student_no,status,score,comment (status and comment optional, status defaults
     * to scored). Rows that fail are reported and skipped; the rest are saved. Locked periods refuse the whole file.
     *
     * @return array{updated: int, skipped: int, errors: list<array{line: int, message: string}>}
     */
    public static function importCsv(Assessment $assessment, string $content, User $by): array
    {
        Sis::assertEnabled();
        self::refuseIfLocked($assessment->classGroup, $assessment->period);

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), fgetcsv($handle) ?: []);
        if (! in_array('student_no', $header, true) || ! in_array('score', $header, true)) {
            fclose($handle);
            throw ValidationException::withMessages(['file' => __('sis_gradebook.error_csv_header')]);
        }

        $result = ['updated' => 0, 'skipped' => 0, 'errors' => []];
        $line = 1;
        while (($cells = fgetcsv($handle)) !== false) {
            $line++;
            if ($cells === [null] || $cells === []) {
                continue;
            }
            $data = array_combine($header, array_pad($cells, count($header), null)) ?: [];
            $studentNo = trim((string) ($data['student_no'] ?? ''));
            $student = $studentNo === '' ? null : Student::where('student_no', $studentNo)->first();
            $member = $student && ClassGroupMember::where('class_group_id', $assessment->class_group_id)->where('student_id', $student->id)->exists();
            if (! $member) {
                $result['skipped']++;
                $result['errors'][] = ['line' => $line, 'message' => __('sis_gradebook.error_unknown_student', ['no' => $studentNo])];
                continue;
            }

            try {
                $row = ['student_id' => $student->id, 'status' => $data['status'] ?? 'scored', 'comment' => $data['comment'] ?? null];
                $score = trim((string) ($data['score'] ?? ''));
                $row['score'] = $score === '' ? null : $score;
                DB::transaction(fn () => self::applyRow($assessment, $assessment->classGroup, $row, $by, 'CSV import'));
                $result['updated']++;
            } catch (ValidationException $e) {
                $result['skipped']++;
                $result['errors'][] = ['line' => $line, 'message' => collect($e->errors())->flatten()->first()];
            }
        }
        fclose($handle);
        self::compute($assessment->classGroup, $assessment->period);

        return $result;
    }

    /**
     * Asks for a change to a score in a locked period. Creates a pending correction with the reason.
     *
     * @param  array{score?: ?float, status?: string, comment?: ?string}  $new
     */
    public static function requestCorrection(AssessmentScore $score, array $new, string $reason, User $by): ScoreCorrection
    {
        Sis::assertEnabled();
        $assessment = $score->assessment;
        if (! self::isLocked($assessment->classGroup, $assessment->period)) {
            throw ValidationException::withMessages(['reason' => __('sis_gradebook.error_not_locked')]);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('sis_gradebook.error_reason_required')]);
        }

        $correction = ScoreCorrection::create([
            'school_id' => Tenant::id(),
            'score_id' => $score->id,
            'assessment_id' => $assessment->id,
            'student_id' => $score->student_id,
            'old_value' => $score->score,
            'new_value' => $new['score'] ?? null,
            'old_status' => $score->status,
            'new_status' => $new['status'] ?? 'scored',
            'reason' => trim($reason),
            'status' => 'pending',
            'requested_by' => $by->id,
        ]);
        SisAudit::record('sis.grades.correction.request', $correction, null, $correction->toArray(), 'ui', $by);

        return $correction;
    }

    /** Approves (applies the change, keeps history) or rejects a pending correction. */
    public static function decideCorrection(ScoreCorrection $correction, bool $approve, ?string $note, User $by): ScoreCorrection
    {
        Sis::assertEnabled();
        if ($correction->status !== 'pending') {
            throw ValidationException::withMessages(['status' => __('sis_gradebook.error_already_decided')]);
        }
        if ((int) $correction->requested_by === (int) $by->id) {
            throw ValidationException::withMessages(['status' => __('sis_gradebook.error_own_correction')]);
        }

        return DB::transaction(function () use ($correction, $approve, $note, $by) {
            $score = AssessmentScore::findOrFail($correction->score_id);
            if ($approve) {
                self::writeScore($score, [
                    'score' => $correction->new_value,
                    'status' => $correction->new_status,
                ], $by, 'Correction #'.$correction->id.': '.$correction->reason);
            }
            $correction->forceFill([
                'status' => $approve ? 'approved' : 'rejected',
                'decided_by' => $by->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ])->save();

            $assessment = $correction->assessment;
            self::compute($assessment->classGroup, $assessment->period);
            SisAudit::record('sis.grades.correction.'.($approve ? 'approve' : 'reject'), $correction, null, $correction->fresh()->toArray(), 'ui', $by);

            return $correction->fresh();
        });
    }

    /**
     * Computes the term mark for every student in the class group for the period and stores it in sis_term_results.
     * Marks the grading scheme as in use. Returns the rows written.
     *
     * @return list<array{student_id: int, percent: ?float, band: ?string, points: ?float}>
     */
    public static function compute(ClassGroup $classGroup, GradingPeriod $period): array
    {
        Sis::assertEnabled();
        $scheme = Grading::schemeFor($classGroup->campus_id, $classGroup->course?->curriculum_id, $classGroup->academic_year_id);
        $absentZero = Tenant::school()?->setting('sis.absent_rule', 'exclude') === 'zero';

        $assessments = Assessment::where('class_group_id', $classGroup->id)->where('grading_period_id', $period->id)->get();
        $studentIds = ClassGroupMember::where('class_group_id', $classGroup->id)
            ->onDate(Carbon::today()->toDateString())->pluck('student_id')->unique()->values();
        $scores = AssessmentScore::whereIn('assessment_id', $assessments->pluck('id'))->get()
            ->groupBy(fn (AssessmentScore $s) => $s->student_id.':'.$s->assessment_id);

        $now = now();
        $ruleVersion = self::ruleVersion($scheme, $absentZero);
        $out = [];
        foreach ($studentIds as $studentId) {
            $weighted = 0.0;
            $weightSum = 0.0;
            foreach ($assessments as $assessment) {
                $score = $scores->get($studentId.':'.$assessment->id)?->first();
                $percent = self::countedPercent($score, $assessment, $absentZero);
                if ($percent === null || (float) $assessment->weight <= 0) {
                    continue;
                }
                $weighted += (float) $assessment->weight * $percent;
                $weightSum += (float) $assessment->weight;
            }

            $percent = $weightSum > 0 ? $weighted / $weightSum : null;
            $band = [];
            if ($percent !== null && $scheme) {
                $percent = Grading::round($scheme, $percent);
                $band = Grading::band($scheme, $percent);
            }
            $row = [
                'percent' => $percent === null ? null : round($percent, 2),
                'band' => $band['label'] ?? null,
                'points' => $band['points'] ?? null,
            ];

            TermResult::updateOrCreate(
                ['student_id' => $studentId, 'class_group_id' => $classGroup->id, 'grading_period_id' => $period->id],
                ['school_id' => Tenant::id(), 'rule_version' => $ruleVersion, 'computed_at' => $now, 'is_demo' => (bool) $classGroup->is_demo] + $row,
            );
            $out[] = ['student_id' => (int) $studentId] + $row;
        }

        if ($scheme && ! $scheme->isLocked()) {
            $scheme->forceFill(['locked_at' => $now])->save();
        }

        return $out;
    }

    /** The percent a score contributes, or null when it is left out of the average. */
    public static function countedPercent(?AssessmentScore $score, Assessment $assessment, bool $absentZero = false): ?float
    {
        if (! $score) {
            return null;
        }

        return match ($score->status) {
            'scored' => $score->score === null || (float) $assessment->max_score <= 0
                ? null
                : min(100, max(0, (float) $score->score / (float) $assessment->max_score * 100)),
            'absent' => $absentZero ? 0.0 : null,
            default => null, // missing, exempt, excused
        };
    }

    /** Text stored with each term result so a reader can see how the mark was made. */
    public static function ruleVersion(?GradingScheme $scheme, bool $absentZero): string
    {
        $scheme = $scheme ? 'scheme '.$scheme->id.' v'.$scheme->version : 'no scheme';

        return 'weighted; '.$scheme.'; absent '.($absentZero ? 'zero' : 'excluded').'; missing excluded';
    }

    /** Applies one row to a score: validates, writes, records history. Returns true when something changed. */
    private static function applyRow(Assessment $assessment, ClassGroup $classGroup, array $row, User $by, ?string $reason): bool
    {
        $studentId = (int) ($row['student_id'] ?? 0);
        if (! ClassGroupMember::where('class_group_id', $classGroup->id)->where('student_id', $studentId)->exists()) {
            throw ValidationException::withMessages(['student_id' => __('sis_gradebook.error_not_in_group')]);
        }

        $status = $row['status'] ?? 'scored';
        if (! in_array($status, AssessmentScore::STATUSES, true)) {
            throw ValidationException::withMessages(['status' => __('sis_gradebook.error_status')]);
        }

        $score = AssessmentScore::firstOrNew(['assessment_id' => $assessment->id, 'student_id' => $studentId], [
            'school_id' => Tenant::id(), 'status' => 'scored', 'version' => 0,
        ]);
        if (array_key_exists('version', $row) && $row['version'] !== null && $score->exists && (int) $row['version'] !== (int) $score->version) {
            throw ValidationException::withMessages(['version' => __('sis_gradebook.error_stale')]);
        }

        $value = null;
        if ($status === 'scored') {
            if (! empty($row['rubric'])) {
                $value = self::rubricScore($assessment, (array) $row['rubric']);
            } elseif (isset($row['score']) && $row['score'] !== '') {
                $value = (float) $row['score'];
            } else {
                $value = null;
            }
            if ($value !== null) {
                if ($value < 0) {
                    throw ValidationException::withMessages(['score' => __('sis_gradebook.error_negative')]);
                }
                if (! $assessment->allow_over_max && $value > (float) $assessment->max_score) {
                    throw ValidationException::withMessages(['score' => __('sis_gradebook.error_over_max', ['max' => $assessment->max_score])]);
                }
            }
        }

        $new = [
            'score' => $value,
            'status' => $status,
            'comment' => array_key_exists('comment', $row) ? ($row['comment'] !== null ? trim((string) $row['comment']) : null) : $score->comment,
            'rubric' => ! empty($row['rubric']) ? $row['rubric'] : null,
        ];

        return self::writeScore($score, $new, $by, $reason);
    }

    /** Writes a score when it differs from the stored one, keeping the before and after values. */
    private static function writeScore(AssessmentScore $score, array $new, User $by, ?string $reason): bool
    {
        $before = $score->exists ? $score->only(['score', 'status', 'comment', 'rubric']) : null;
        $after = [
            'score' => $new['score'] ?? null,
            'status' => $new['status'] ?? 'scored',
            'comment' => $new['comment'] ?? ($score->comment ?? null),
            'rubric' => $new['rubric'] ?? null,
        ];
        if ($before !== null) {
            $before = ['score' => $before['score'] === null ? null : (float) $before['score'], 'status' => $before['status'],
                'comment' => $before['comment'], 'rubric' => $before['rubric']];
            if ($before == $after) {
                return false;
            }
        }

        $score->fill($after + ['entered_by' => $by->id]);
        $score->version = ($score->exists ? (int) $score->version : 0) + 1;
        $score->save();

        ScoreChange::create([
            'school_id' => Tenant::id(), 'score_id' => $score->id, 'before' => $before,
            'after' => $after, 'reason' => $reason ? mb_substr($reason, 0, 255) : null, 'user_id' => $by->id, 'created_at' => now(),
        ]);

        return true;
    }

    /** Average rubric level as a share of the top level, scaled to the assessment's max score. */
    private static function rubricScore(Assessment $assessment, array $levels): float
    {
        $values = array_map(fn ($v) => (float) $v, array_values($levels));
        foreach ($values as $v) {
            if ($v < 0 || $v > self::RUBRIC_TOP) {
                throw ValidationException::withMessages(['rubric' => __('sis_gradebook.error_rubric_level', ['top' => self::RUBRIC_TOP])]);
            }
        }
        if ($values === []) {
            throw ValidationException::withMessages(['rubric' => __('sis_gradebook.error_rubric_empty')]);
        }

        return round(array_sum($values) / count($values) / self::RUBRIC_TOP * (float) $assessment->max_score, 2);
    }

    private static function refuseIfLocked(ClassGroup $classGroup, GradingPeriod $period): void
    {
        if (self::isLocked($classGroup, $period)) {
            throw ValidationException::withMessages(['locked' => __('sis_gradebook.error_locked')]);
        }
    }
}
