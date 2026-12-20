<?php

namespace App\Services\Sis;

use App\Models\Grade;
use App\Models\ReenrolmentCycle;
use App\Models\ReenrolmentRecord;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\Enrollment;
use App\Models\Sis\RolloverItem;
use App\Models\Sis\RolloverRun;
use App\Models\Sis\SectionPlacement;
use App\Models\Section;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Year-end rollover (SIS-14, screen 9). preview() proposes one action per active student of the from-year. apply()
 * takes a backup first, then applies each item in its own transaction. An applied item is never applied again, so a
 * failed run can be retried safely (retry() only re-runs failed items). Prior-year records are never changed beyond
 * closing the student's from-year enrollment, which is what a lifecycle step does.
 *
 * Default proposal:
 *  - no re-enrolment cycle for the to-year: promote (graduate on the last grade)
 *  - re-enrolment Confirmed: promote (graduate on the last grade)
 *  - re-enrolment Not returning: withdraw (a suggestion, never applied silently: it still needs the row to be chosen)
 *  - cycle exists but no record, or any other status: decision (blocks apply until chosen or left as is)
 */
class Rollover
{
    /** Creates a preview for a from-year to a to-year, or refreshes the open preview for the same two years. */
    public static function preview(AcademicYear $from, AcademicYear $to, ?User $by = null): RolloverRun
    {
        Sis::assertEnabled();
        if ($from->id === $to->id) {
            throw new SisRuleException(__('sis_rollover.error_same_year'));
        }
        if (! in_array($to->status, ['draft', 'active'], true)) {
            throw new SisRuleException(__('sis_rollover.error_to_year'));
        }

        $run = RolloverRun::firstOrCreate(
            ['from_year_id' => $from->id, 'to_year_id' => $to->id, 'status' => 'preview'],
            ['school_id' => $from->school_id, 'created_by' => $by?->id, 'is_demo' => (bool) $from->is_demo]
        );

        $cycle = ReenrolmentCycle::where('academic_year', $to->starts_on->year)->first();
        $records = $cycle ? ReenrolmentRecord::where('cycle_id', $cycle->id)->get()->keyBy('student_id') : collect();
        $grades = Grade::orderBy('sort_order')->get();

        Enrollment::with('student')
            ->where('academic_year_id', $from->id)
            ->whereIn('status', ['active', 'pending'])
            ->orderBy('id')
            ->get()
            ->each(function (Enrollment $enrollment) use ($run, $to, $cycle, $records, $grades) {
                $existing = RolloverItem::where('run_id', $run->id)->where('student_id', $enrollment->student_id)->first();
                if ($existing && $existing->status === 'applied') {
                    return;
                }

                [$proposed, $reason] = self::propose($enrollment, $cycle, $records->get($enrollment->student_id), $grades);
                $current = $grades->firstWhere('id', $enrollment->grade_id);
                $target = match ($proposed) {
                    'promote' => $current ? $grades->firstWhere('sort_order', '>', $current->sort_order) : null,
                    'retain' => $current,
                    default => null,
                };

                RolloverItem::updateOrCreate(
                    ['run_id' => $run->id, 'student_id' => $enrollment->student_id],
                    [
                        'school_id' => $run->school_id,
                        'enrollment_id' => $enrollment->id,
                        'proposed_action' => $proposed,
                        'chosen_action' => $existing?->chosen_action ?? $proposed,
                        'reason' => Str::limit($reason, 300, ''),
                        'next_grade_id' => $target?->id,
                        'next_section_id' => self::nextSectionId($enrollment, $to, $target),
                        'status' => 'pending',
                        'error' => null,
                    ]
                );
            });

        return $run->refresh();
    }

    /** @return array{0: string, 1: string} proposed action and the reason shown on the row */
    private static function propose(Enrollment $enrollment, ?ReenrolmentCycle $cycle, ?ReenrolmentRecord $record, Collection $grades): array
    {
        $current = $grades->firstWhere('id', $enrollment->grade_id);
        $next = $current ? $grades->firstWhere('sort_order', '>', $current->sort_order) : null;
        $advance = $next ? 'promote' : 'graduate';

        if ($cycle === null) {
            return [$advance, __('sis_rollover.reason_no_cycle')];
        }
        if ($record === null) {
            return ['decision', __('sis_rollover.reason_no_record')];
        }

        return match ($record->status) {
            'Confirmed' => [$advance, __('sis_rollover.reason_confirmed')],
            'Not returning' => ['withdraw', __('sis_rollover.reason_not_returning').': '.($record->reason ?: '-')],
            default => ['decision', __('sis_rollover.reason_status', ['status' => $record->status])],
        };
    }

    /** The section with the same name in the target grade, when the to-year has one. */
    private static function nextSectionId(Enrollment $enrollment, AcademicYear $to, ?Grade $target): ?int
    {
        if (! $target) {
            return null;
        }
        $name = SectionPlacement::where('enrollment_id', $enrollment->id)->orderByDesc('starts_on')->first()?->section?->name;
        if (! $name) {
            return null;
        }

        return Section::where('academic_year_id', $to->id)->where('grade_id', $target->id)
            ->where('campus_id', $enrollment->campus_id)->where('name', $name)->value('id');
    }

    /**
     * Applies a preview. Takes a backup first (once per run). Blocks while a row is still a decision.
     * Each item runs in its own transaction; failures are stored on the item and the run ends as failed.
     */
    public static function apply(RolloverRun $run, ?User $by = null): RolloverRun
    {
        Sis::assertEnabled();
        if (! in_array($run->status, ['preview', 'failed'], true)) {
            throw new SisRuleException(__('sis_rollover.error_not_applicable'));
        }
        if ($run->items()->whereIn('status', ['pending', 'failed'])->where('chosen_action', 'decision')->exists()) {
            throw new SisRuleException(__('sis_rollover.error_decisions'));
        }

        if (! $run->backup_path) {
            $school = \App\Models\School::findOrFail($run->school_id);
            $run->forceFill(['backup_path' => SisBackup::write($school)])->save();
        }

        $run->forceFill(['status' => 'applying', 'applied_by' => $by?->id, 'applied_at' => now()])->save();

        $run->items()->whereIn('status', ['pending', 'failed'])->orderBy('id')->pluck('id')
            ->each(fn ($id) => self::applyItem((int) $id, $run->fresh()));

        $failed = $run->items()->where('status', 'failed')->exists();
        $run->forceFill(['status' => $failed ? 'failed' : 'done', 'finished_at' => now()])->save();

        return $run->refresh();
    }

    /** Retry: failed items go back to pending and the run is applied again. Applied items are not touched. */
    public static function retry(RolloverRun $run, ?User $by = null, ?array $ids = null): RolloverRun
    {
        Sis::assertEnabled();
        $query = $run->items()->where('status', 'failed');
        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }
        $query->update(['status' => 'pending', 'error' => null]);

        return self::apply($run, $by);
    }

    /** One item, in its own transaction. Safe to call again: an applied item is left alone. */
    private static function applyItem(int $itemId, RolloverRun $run): void
    {
        try {
            $status = DB::transaction(function () use ($itemId, $run) {
                $item = RolloverItem::lockForUpdate()->findOrFail($itemId);
                if ($item->status === 'applied') {
                    return 'applied';
                }
                if (in_array($item->chosen_action, ['leave', 'decision'], true)) {
                    return 'skipped';
                }

                $enrollment = Enrollment::find($item->enrollment_id);
                if (! $enrollment || ! in_array($enrollment->status, ['active', 'pending'], true)) {
                    // Already moved on (an earlier apply or a manual lifecycle step): nothing left to do.
                    return 'applied';
                }

                $student = $enrollment->student;
                $effective = $run->toYear->starts_on->toDateString();
                $data = ['effective_on' => $effective, 'reason' => $item->reason];

                match ($item->chosen_action) {
                    'promote' => Lifecycle::apply($student, 'promote', $data + [
                        'academic_year_id' => $run->to_year_id, 'campus_id' => $enrollment->campus_id,
                        'grade_id' => $item->next_grade_id, 'section_id' => $item->next_section_id,
                    ]),
                    'retain' => Lifecycle::apply($student, 'retain', $data + [
                        'academic_year_id' => $run->to_year_id, 'campus_id' => $enrollment->campus_id,
                        'grade_id' => $enrollment->grade_id, 'section_id' => $item->next_section_id,
                    ]),
                    'graduate' => Lifecycle::apply($student, 'graduate', $data + ['contact_consent' => false]),
                    'withdraw' => Lifecycle::apply($student, 'withdraw', $data),
                    default => throw new SisRuleException(__('sis_rollover.error_unknown_action')),
                };

                return 'applied';
            });

            RolloverItem::whereKey($itemId)->update([
                'status' => $status,
                'applied_at' => $status === 'applied' ? now() : null,
                'error' => null,
            ]);
        } catch (Throwable $e) {
            RolloverItem::whereKey($itemId)->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 500)]);
        }
    }

    /** Cancels a preview that has not been applied. */
    public static function cancel(RolloverRun $run): RolloverRun
    {
        if ($run->status !== 'preview') {
            throw new SisRuleException(__('sis_rollover.error_not_applicable'));
        }
        $run->forceFill(['status' => 'cancelled', 'finished_at' => now()])->save();

        return $run->refresh();
    }

    /** Summary counts for the preview header: promote, retain, graduate, withdraw, needsDecision. */
    public static function summary(RolloverRun $run): array
    {
        $counts = $run->items()->reorder()->selectRaw('chosen_action, count(*) as n')->groupBy('chosen_action')->pluck('n', 'chosen_action');

        return [
            'promote' => (int) ($counts['promote'] ?? 0),
            'retain' => (int) ($counts['retain'] ?? 0),
            'graduate' => (int) ($counts['graduate'] ?? 0),
            'withdraw' => (int) ($counts['withdraw'] ?? 0),
            'needsDecision' => (int) ($counts['decision'] ?? 0),
            'leave' => (int) ($counts['leave'] ?? 0),
        ];
    }
}
