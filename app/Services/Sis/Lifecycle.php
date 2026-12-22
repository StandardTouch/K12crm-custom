<?php

namespace App\Services\Sis;

use App\Models\Alumnus;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Section;
use App\Models\ReenrolmentCycle;
use App\Models\ReenrolmentRecord;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\Enrollment;
use App\Models\Sis\LifecycleEvent;
use App\Models\Sis\SectionPlacement;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Student lifecycle (SIS-14): promote, retain, transfer, withdraw, graduate, archive, reactivate.
 *
 * Each step closes the open enrollment (status set, ends_on the day before the effective date) and its section
 * placements and class group memberships, opens a new enrollment where the step moves the student on, and updates
 * students.sis_status. Old rows are never deleted. Every step writes a lifecycle event, an audit row and a SyncEvent
 * to the CRM, and updates the student's re-enrolment record when there is one for next year.
 *
 * Re-running a step that already happened (for example a rollover retry) does not duplicate rows: the new
 * enrollment is found by student, year and status before it is created.
 */
class Lifecycle
{
    /** Steps that need an open enrollment to close. */
    private const NEEDS_OPEN = ['promote', 'retain', 'transfer', 'withdraw', 'graduate'];

    /** Steps that open a new enrollment. */
    private const OPENS = ['promote', 'retain', 'reactivate'];

    /** Enrollment status a closed row gets, per step. */
    private const CLOSE_STATUS = [
        'promote' => 'completed', 'retain' => 'completed', 'transfer' => 'transferred',
        'withdraw' => 'withdrawn', 'graduate' => 'graduated',
    ];

    /** Student sis_status after each step. */
    private const STUDENT_STATUS = [
        'promote' => 'active', 'retain' => 'active', 'reactivate' => 'active', 'withdraw' => 'withdrawn',
        'graduate' => 'graduated', 'archive' => 'archived',
    ];

    /**
     * Runs one lifecycle step. $data keys: effective_on (Y-m-d), reason, leaving_letter, contact_consent (graduate),
     * academic_year_id, campus_id, grade_id, section_id (steps that open an enrollment), out_of_school (transfer).
     *
     * @param  array<string, mixed>  $data
     */
    public static function apply(Student $student, string $type, array $data, ?User $by = null): LifecycleEvent
    {
        Sis::assertEnabled();
        if (! in_array($type, LifecycleEvent::TYPES, true)) {
            throw new SisRuleException(__('sis_lifecycle.error_type'));
        }
        $effective = Carbon::parse($data['effective_on'] ?? today()->toDateString())->startOfDay();
        $outOfSchool = $type === 'transfer' && (bool) ($data['out_of_school'] ?? false);
        $opens = in_array($type, self::OPENS, true) || ($type === 'transfer' && ! $outOfSchool);

        return DB::transaction(function () use ($student, $type, $data, $by, $effective, $outOfSchool, $opens) {
            $student = Student::lockForUpdate()->findOrFail($student->getKey());
            $fromStatus = $student->sis_status;
            $open = Enrollment::where('student_id', $student->id)->whereIn('status', ['active', 'pending'])
                ->lockForUpdate()->orderBy('id')->get();

            self::validate($type, $open, $effective, $data, $opens);

            $grade = $open->isNotEmpty() ? Grade::find($open->first()->grade_id) : null;
            $closeStatus = self::CLOSE_STATUS[$type] ?? null;
            $endsOn = $effective->copy()->subDay();

            if ($closeStatus) {
                foreach ($open as $enrollment) {
                    $enrollment->forceFill(['status' => $closeStatus, 'ends_on' => $endsOn])->save();
                    self::closeRows(SectionPlacement::where('enrollment_id', $enrollment->id), $effective, $endsOn);
                }
                self::closeRows(ClassGroupMember::where('student_id', $student->id), $effective, $endsOn);
            }

            $newEnrollment = null;
            if ($opens) {
                $newEnrollment = Enrollment::firstOrCreate(
                    [
                        'student_id' => $student->id,
                        'academic_year_id' => (int) $data['academic_year_id'],
                        'status' => 'active',
                    ],
                    [
                        'school_id' => $student->school_id, 'campus_id' => (int) $data['campus_id'],
                        'grade_id' => (int) $data['grade_id'], 'starts_on' => $effective->toDateString(),
                        'source' => 'direct', 'is_demo' => (bool) $student->is_demo,
                    ]
                );

                if (! empty($data['section_id'])) {
                    SectionPlacement::firstOrCreate(
                        ['enrollment_id' => $newEnrollment->id, 'section_id' => (int) $data['section_id']],
                        ['school_id' => $student->school_id, 'student_id' => $student->id, 'starts_on' => $effective->toDateString()]
                    );
                }
            }

            $status = self::STUDENT_STATUS[$type] ?? $student->sis_status;
            if ($type === 'transfer') {
                $status = $outOfSchool ? 'transferred' : 'active';
            }
            $student->forceFill(['sis_status' => $status])->save();

            $event = LifecycleEvent::create([
                'school_id' => $student->school_id,
                'student_id' => $student->id,
                'type' => $type,
                'effective_on' => $effective->toDateString(),
                'reason' => isset($data['reason']) ? Str::limit((string) $data['reason'], 300, '') : null,
                'leaving_letter' => (bool) ($data['leaving_letter'] ?? false),
                'actor_id' => $by?->id,
                'approved_by' => $by?->id,
                'data' => [
                    'from_status' => $fromStatus,
                    'closed_enrollment_ids' => $open->pluck('id')->values()->all(),
                    'new_enrollment_id' => $newEnrollment?->id,
                    'out_of_school' => $outOfSchool,
                    'campus_id' => $data['campus_id'] ?? null,
                    'grade_id' => $data['grade_id'] ?? null,
                    'section_id' => $data['section_id'] ?? null,
                ],
            ]);

            if ($type === 'graduate') {
                self::recordAlumnus($student, $grade, $effective, (bool) ($data['contact_consent'] ?? false));
            }

            self::renewalBack($student, $type, $effective, $outOfSchool, $event->reason);

            SyncEvents::record('out', 'crm', 'lifecycle_'.$type, [
                'student_id' => $student->id, 'student_no' => $student->student_no, 'effective_on' => $event->effective_on->toDateString(),
                'sis_status' => $status,
            ], "lifecycle:{$event->id}", $event, 'done');

            SisAudit::record('lifecycle.'.$type, $student, ['sis_status' => $fromStatus], ['effective_on' => $event->effective_on->toDateString(), 'sis_status' => $status, 'reason' => $event->reason], $by ? 'ui' : 'system', $by);

            return $event;
        });
    }

    /** Refuses a step that does not fit the student's current state, with a sentence the user can act on. */
    private static function validate(string $type, $open, Carbon $effective, array $data, bool $opens): void
    {
        if (in_array($type, self::NEEDS_OPEN, true) && $open->isEmpty()) {
            throw new SisRuleException(__('sis_lifecycle.error_no_open'));
        }
        if (in_array($type, ['archive', 'reactivate'], true) && $open->isNotEmpty()) {
            throw new SisRuleException(__('sis_lifecycle.error_still_enrolled'));
        }
        if ($open->contains(fn (Enrollment $e) => $effective->lte(Carbon::parse($e->starts_on)))) {
            throw new SisRuleException(__('sis_lifecycle.error_before_start'));
        }
        if ($opens && (empty($data['academic_year_id']) || empty($data['campus_id']) || empty($data['grade_id']))) {
            throw new SisRuleException(__('sis_lifecycle.error_target'));
        }
        if ($opens && ! AcademicYear::whereKey($data['academic_year_id'])->exists()) {
            throw new SisRuleException(__('sis_lifecycle.error_target'));
        }
        if ($opens) {
            // Campus, grade and section ids must belong to this school (the models are school-scoped).
            if (! Campus::whereKey($data['campus_id'])->exists() || ! Grade::whereKey($data['grade_id'])->exists()) {
                throw new SisRuleException(__('sis_lifecycle.error_target'));
            }
            $year = AcademicYear::find($data['academic_year_id']);
            if ($year->campus_id && (int) $year->campus_id !== (int) $data['campus_id']) {
                throw new SisRuleException(__('sis_lifecycle.error_target'));
            }
            if (! empty($data['section_id'])) {
                $fits = Section::whereKey($data['section_id'])
                    ->where('academic_year_id', $data['academic_year_id'])
                    ->where('campus_id', $data['campus_id'])
                    ->where('grade_id', $data['grade_id'])
                    ->exists();
                if (! $fits) {
                    throw new SisRuleException(__('sis_lifecycle.error_section_mismatch'));
                }
            }
        }
    }

    /** Ends rows that run past the effective date. A row that starts on or after it ends on its start day. */
    private static function closeRows($query, Carbon $effective, Carbon $endsOn): void
    {
        $query->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $effective->toDateString()))
            ->get()
            ->each(function ($row) use ($effective, $endsOn) {
                $start = Carbon::parse($row->starts_on)->startOfDay();
                $row->forceFill(['ends_on' => $start->gte($effective) ? $start : $endsOn])->save();
            });
    }

    /** The CRM alumnus record for a graduate: one per family and name, updated on a second graduation. */
    private static function recordAlumnus(Student $student, ?Grade $grade, Carbon $effective, bool $consent): void
    {
        $family = $student->family;
        Alumnus::updateOrCreate(
            ['family_id' => $student->family_id, 'name' => $student->fullName()],
            [
                'last_grade' => $grade?->name,
                'leaving_year' => $effective->year,
                'contact_email' => $family?->primary_email,
                'contact_consent' => $consent,
            ]
        );
    }

    /**
     * Withdrawal, graduation and leaving the school update the re-enrolment record for next year, so the CRM
     * renewal list shows "Not returning" with the reason. The next year is the first school year that starts after
     * the effective date.
     */
    private static function renewalBack(Student $student, string $type, Carbon $effective, bool $outOfSchool, ?string $reason): void
    {
        if (! in_array($type, ['withdraw', 'graduate'], true) && ! $outOfSchool) {
            return;
        }

        $nextStart = AcademicYear::where('starts_on', '>', $effective->toDateString())->orderBy('starts_on')->value('starts_on');
        $nextYear = $nextStart ? Carbon::parse($nextStart)->year : $effective->year + 1;
        $cycle = ReenrolmentCycle::where('academic_year', $nextYear)->first();
        if (! $cycle) {
            return;
        }

        $why = $reason ?: ($type === 'graduate' ? 'Graduated' : 'Left the school');
        ReenrolmentRecord::where('cycle_id', $cycle->id)->where('student_id', $student->id)->get()
            ->each(function (ReenrolmentRecord $record) use ($why) {
                $from = $record->status;
                $record->forceFill([
                    'status' => 'Not returning',
                    'reason' => Str::limit($why, 300, ''),
                    'responded_at' => now(),
                ])->save();
                \App\Services\StatusChanges::record($record, $from, 'Not returning', 'system', null, $record->reason);
            });
    }
}
