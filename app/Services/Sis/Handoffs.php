<?php

namespace App\Services\Sis;

use App\Models\Application;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Section;
use App\Models\Sis\Enrollment;
use App\Models\Sis\Handoff;
use App\Models\Sis\ReconciliationItem;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StudentGuardian;
use App\Models\Student;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Admissions handoff (SIS-04, SIS-21): one enrolled application becomes one active student in one enrollment.
 *
 * queue() runs when Pipeline moves an application to Enrolled with SIS on. It is idempotent per application.
 * approve() does the work in one transaction with a row lock, so a retry or a double click gives one student
 * number, one enrollment and one placement. Any failure is saved on the handoff (status failed, error, attempts)
 * and nothing half-done is kept.
 *
 * Identity matching is by child only. Two children who share a guardian phone are never merged.
 */
class Handoffs
{
    /** Queues the handoff for an enrolled application. Auto-approves when the school turns that setting on. */
    public static function queue(Application $app): Handoff
    {
        Sis::assertEnabled();

        $handoff = Handoff::createOrFirst(
            ['application_id' => $app->id],
            ['school_id' => $app->school_id, 'idempotency_key' => "app:{$app->id}", 'status' => 'waiting', 'attempts' => 0]
        );

        if ($handoff->wasRecentlyCreated) {
            self::logStatus($handoff, null, 'waiting', null);
            if (self::autoApprove($app->school_id)) {
                return self::approve($handoff, null);
            }
        }

        return $handoff;
    }

    /** Queues every application in stage Enrolled that has no handoff yet. Returns how many were queued. */
    public static function queueExisting(): int
    {
        Sis::assertEnabled();

        $count = 0;
        Application::where('stage', 'Enrolled')
            ->whereNotIn('id', Handoff::query()->select('application_id'))
            ->orderBy('id')
            ->get()
            ->each(function (Application $app) use (&$count) {
                self::queue($app);
                $count++;
            });

        return $count;
    }

    /**
     * Turns a handoff into a student and an enrollment. Safe to call again: a done handoff is returned as it is.
     * A handoff that needs a decision stops in review with a reconciliation item.
     */
    public static function approve(Handoff $handoff, ?User $by = null): Handoff
    {
        Sis::assertEnabled();
        $id = $handoff->getKey();
        $from = Handoff::whereKey($id)->value('status');

        try {
            return DB::transaction(fn () => self::attempt($id, $by));
        } catch (Throwable $e) {
            Handoff::whereKey($id)->update([
                'status' => 'failed',
                'error' => Str::limit($e->getMessage(), 1000),
                'error_code' => $e instanceof SisRuleException ? ($e->errorCode ?? 'rule') : 'unexpected',
            ]);
            Handoff::whereKey($id)->increment('attempts');

            // Written after the rollback, so the history row is kept.
            $fresh = Handoff::findOrFail($id);
            self::logStatus($fresh, $from, 'failed', $by, ['error' => Str::limit($e->getMessage(), 300), 'error_code' => $fresh->error_code]);

            return $fresh;
        }
    }

    /** Explicit decision on a review item: link to an existing student, create a new one, or hold. */
    public static function resolve(ReconciliationItem $item, string $action, ?int $studentId, User $by, ?string $note = null): Handoff
    {
        Sis::assertEnabled();

        if (! in_array($action, ['link', 'create_new', 'hold'], true)) {
            throw new SisRuleException(__('sis_handoff.error_unknown_action'));
        }

        $handoffId = DB::transaction(function () use ($item, $action, $studentId, $by, $note) {
            $item = ReconciliationItem::lockForUpdate()->findOrFail($item->getKey());
            if ($item->status === 'resolved') {
                throw new SisRuleException(__('sis_handoff.error_already_resolved'));
            }

            $handoff = Handoff::lockForUpdate()->findOrFail($item->handoff_id);
            $app = Application::findOrFail($handoff->application_id);

            if ($action === 'hold') {
                $item->update(['resolution' => 'hold', 'note' => $note]);
                SisAudit::record('handoff.hold', $handoff, ['status' => $handoff->status], ['status' => $handoff->status, 'item_id' => $item->id, 'note' => $note], 'ui', $by);

                return $handoff->id;
            }

            if ($action === 'link') {
                $target = $studentId ? Student::find($studentId) : null;
                if (! $target) {
                    throw new SisRuleException(__('sis_handoff.error_pick_student'));
                }
                if ($target->family_id === $app->family_id && self::normalise($target) !== self::normalise($app->student)) {
                    throw new SisRuleException(__('sis_handoff.error_siblings'));
                }
                $handoff->student_id = $target->id;
            } else {
                if (blank($note)) {
                    throw new SisRuleException(__('sis_handoff.error_reason_required'));
                }
                $handoff->student_id = $app->student_id;
            }

            $handoff->save();
            $item->update(['status' => 'resolved', 'resolution' => $action, 'note' => $note, 'resolved_by' => $by->id, 'resolved_at' => now()]);

            return $handoff->id;
        });

        return self::approve(Handoff::findOrFail($handoffId), $by);
    }

    /** The work itself. Runs inside a transaction that approve() opened. */
    private static function attempt(int $handoffId, ?User $by): Handoff
    {
        $handoff = Handoff::lockForUpdate()->findOrFail($handoffId);

        if ($handoff->status === 'done') {
            return $handoff;
        }
        if ($handoff->status === 'review' && $handoff->items()->where('status', 'open')->exists()) {
            return $handoff;
        }

        $app = Application::with(['family', 'campus', 'grade'])->findOrFail($handoff->application_id);
        $school = School::findOrFail($app->school_id);
        $intake = (int) $app->academic_year;
        $year = Sis::yearForIntake((int) $app->campus_id, $intake);
        if (! $year) {
            throw SisRuleException::coded(__('sis_handoff.error_no_intake_year', ['year' => \App\Support\YearLabel::format($intake, $school, app()->getLocale() === 'ar')]), 'no_year');
        }

        $explicit = $handoff->student_id !== null;
        $student = $explicit ? Student::findOrFail($handoff->student_id) : Student::findOrFail($app->student_id);

        // Before the missing-field and identity checks, so form answers count in both.
        if ($student->id === $app->student_id) {
            Students::fillFromApplication($student, $app);
            $student->refresh();
        }

        $missing = collect(['first_name', 'last_name', 'date_of_birth'])->filter(fn (string $f) => blank($student->{$f}))->values();
        if ($missing->isNotEmpty()) {
            $item = ReconciliationItem::where('handoff_id', $handoff->id)->where('kind', 'missing_field')->where('status', 'open')->first();
            $item ??= ReconciliationItem::create([
                'school_id' => $handoff->school_id, 'handoff_id' => $handoff->id, 'kind' => 'missing_field',
                'candidates' => [], 'status' => 'open',
            ]);
            $item->update(['candidates' => ['missing' => $missing->all()]]);
            self::sendToReview($handoff, 'missing_field', $by);

            return $handoff->refresh();
        }
        ReconciliationItem::where('handoff_id', $handoff->id)->where('kind', 'missing_field')->where('status', 'open')
            ->update(['status' => 'resolved', 'resolution' => 'fixed', 'resolved_at' => now()]);

        if (! $explicit) {
            $matches = self::matches($student);
            if ($matches->isNotEmpty()) {
                $item = ReconciliationItem::where('handoff_id', $handoff->id)->where('kind', 'student_match')->where('status', 'open')->first();
                $item ??= ReconciliationItem::create([
                    'school_id' => $handoff->school_id, 'handoff_id' => $handoff->id, 'kind' => 'student_match',
                    'candidates' => [], 'status' => 'open',
                ]);
                $item->update(['candidates' => $matches->values()->all()]);
                self::sendToReview($handoff, 'student_match', $by);

                return $handoff->refresh();
            }
        }

        $student->forceFill([
            'student_no' => $student->student_no ?: StudentNumbers::next($school),
            'sis_status' => 'active',
        ])->save();

        $guardian = \App\Services\Guardians::ensureForApplication($app, $student->family);
        Students::linkGuardians($student);
        if ($guardian) {
            $handoffId = $handoff->id;
            DB::afterCommit(fn () => \App\Services\Guardians::invite($guardian, 'handoff:'.$handoffId));
        }

        $startsOn = Students::startDateFor($year);
        $enrollment = Enrollment::firstOrCreate(
            ['application_id' => $app->id],
            [
                'school_id' => $handoff->school_id, 'student_id' => $student->id, 'academic_year_id' => $year->id,
                'campus_id' => $app->campus_id, 'grade_id' => $app->grade_id, 'status' => 'active',
                'starts_on' => $startsOn->toDateString(), 'source' => 'crm', 'is_demo' => (bool) $app->is_demo,
            ]
        );

        if ($app->section_id && ! SectionPlacement::where('enrollment_id', $enrollment->id)->exists()) {
            // A section of another grade, campus or year is skipped: the child shows as unplaced. No seat check,
            // because admissions already counted this seat in sections.enrolled.
            $section = Section::find($app->section_id);
            if ($section && Students::sectionProblem($section, $enrollment) === null) {
                SectionPlacement::create([
                    'school_id' => $handoff->school_id, 'enrollment_id' => $enrollment->id, 'student_id' => $student->id,
                    'section_id' => $section->id, 'starts_on' => $enrollment->starts_on,
                ]);
            }
        }

        $app->forceFill(['sis_enrollment_id' => $enrollment->id])->save();

        $before = ['status' => $handoff->status];
        $handoff->forceFill([
            'status' => 'done', 'student_id' => $student->id, 'enrollment_id' => $enrollment->id, 'error' => null, 'error_code' => null,
            'attempts' => $handoff->attempts + 1, 'approved_by' => $by?->id, 'approved_at' => now(),
        ])->save();

        SyncEvents::record('out', 'crm', 'enrollment_created', [
            'application_id' => $app->id, 'enrollment_id' => $enrollment->id, 'student_no' => $student->student_no,
        ], "enrollment_created:{$enrollment->id}", $enrollment, 'done');

        SisAudit::record('handoff.approve', $handoff, $before, ['status' => 'done', 'student_id' => $student->id, 'enrollment_id' => $enrollment->id], $by ? 'ui' : 'system', $by);

        return $handoff->refresh();
    }

    private static function sendToReview(Handoff $handoff, string $kind, ?User $by): void
    {
        $was = $handoff->status;
        $handoff->update(['status' => 'review']);
        if ($was !== 'review') {
            self::logStatus($handoff, $was, 'review', $by, ['kind' => $kind]);
        }
    }

    /** One history row per status change: who, when, from and to. */
    private static function logStatus(Handoff $handoff, ?string $from, string $to, ?User $by, array $extra = []): void
    {
        SisAudit::record('handoff.status', $handoff, ['status' => $from], ['status' => $to] + $extra, $by ? 'ui' : 'system', $by);
    }

    /**
     * Existing students of the school that look like the incoming child: same normalised name and date of birth
     * in another family, or the same national ID anywhere in the school.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    public static function matches(Student $student, bool $includeSameFamily = false): \Illuminate\Support\Collection
    {
        $name = self::normaliseName($student);
        $nationalId = self::normaliseId($student->national_id);

        return Student::query()
            ->when($student->exists, fn ($q) => $q->where('id', '!=', $student->id))
            ->where(function ($q) use ($student) {
                $q->where('date_of_birth', $student->date_of_birth)->orWhereNotNull('national_id');
            })
            ->get()
            ->filter(function (Student $other) use ($student, $name, $nationalId, $includeSameFamily) {
                $sameName = self::normaliseName($other) === $name && $other->date_of_birth?->toDateString() === $student->date_of_birth?->toDateString()
                    && ($includeSameFamily || $other->family_id !== $student->family_id);
                $sameId = $nationalId !== '' && self::normaliseId($other->national_id) === $nationalId;

                return $sameName || $sameId;
            })
            ->map(fn (Student $other) => [
                'student_id' => $other->id,
                'student_no' => $other->student_no,
                'name' => $other->fullName(),
                'date_of_birth' => $other->date_of_birth?->toDateString(),
                'family_id' => $other->family_id,
                'reason' => self::normaliseId($other->national_id) === $nationalId && $nationalId !== '' ? 'national_id' : 'name_and_birth_date',
            ])
            ->values();
    }

    private static function autoApprove(int $schoolId): bool
    {
        return (bool) School::find($schoolId)?->setting('sis.handoff.auto_approve', false);
    }

    private static function normaliseName(Student $student): string
    {
        return Str::lower(trim(preg_replace('/\s+/', ' ', $student->first_name.' '.$student->last_name)));
    }

    private static function normalise(?Student $student): string
    {
        return $student ? self::normaliseName($student) : '';
    }

    private static function normaliseId(?string $value): string
    {
        return Str::upper((string) preg_replace('/\s+/', '', (string) $value));
    }
}
