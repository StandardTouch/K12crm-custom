<?php

namespace App\Services\Sis;

use App\Models\Sis\SafeguardingCase;
use App\Models\Sis\SafeguardingEntry;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Safeguarding cases (SIS-28). Only sis_safeguarding.view sees cases. Every view is written to sis_audit_logs.
 * Export needs sis_safeguarding.edit and a written reason, and the export itself is audited.
 */
class Safeguarding
{
    public const CATEGORIES = ['neglect', 'physical', 'emotional', 'sexual', 'online', 'other'];

    public const ENTRY_KINDS = ['timeline', 'disclosure', 'referral', 'review'];

    public static function canView(User $viewer): bool
    {
        return (bool) $viewer->can('sis_safeguarding.view');
    }

    /** Cases for a student. Each case shown is logged as viewed. */
    public static function casesFor(User $viewer, Student $student): Collection
    {
        Sis::assertEnabled();
        if (! self::canView($viewer)) {
            return collect();
        }

        $cases = SafeguardingCase::with(['entries' => fn ($q) => $q->orderBy('occurred_at'), 'lead:id,name'])
            ->where('student_id', $student->id)->orderByDesc('opened_on')->get();
        foreach ($cases as $case) {
            SisAudit::record('safeguarding.view', $case, null, null, 'ui', $viewer);
        }

        return $cases;
    }

    /** @param  array<string, mixed>  $data */
    public static function openCase(Student $student, array $data, User $by): SafeguardingCase
    {
        Sis::assertEnabled();

        return DB::transaction(function () use ($student, $data, $by) {
            $prefix = 'SG-'.Carbon::today()->format('Ym').'-';
            $count = SafeguardingCase::where('ref_no', 'like', $prefix.'%')->lockForUpdate()->count();
            $case = SafeguardingCase::create([
                'student_id' => $student->id, 'ref_no' => $prefix.str_pad((string) ($count + 1), 3, '0', STR_PAD_LEFT),
                'category' => $data['category'], 'status' => 'open', 'opened_on' => Carbon::today()->toDateString(),
                'lead_user_id' => $data['lead_user_id'] ?? $by->id, 'summary' => $data['summary'] ?? null,
            ]);
            SisAudit::record('safeguarding.open', $case, null, ['category' => $case->category, 'lead_user_id' => $case->lead_user_id], 'ui', $by);

            return $case;
        });
    }

    /** @param  array<string, mixed>  $data */
    public static function addEntry(SafeguardingCase $case, array $data, User $by): SafeguardingEntry
    {
        Sis::assertEnabled();
        $entry = SafeguardingEntry::create([
            'case_id' => $case->id, 'kind' => $data['kind'], 'occurred_at' => $data['occurred_at'], 'body' => $data['body'],
            'review_on' => $data['review_on'] ?? null, 'created_by' => $by->id,
        ]);
        SisAudit::record('safeguarding.entry', $case, null, ['entry_id' => $entry->id, 'kind' => $entry->kind], 'ui', $by);

        return $entry;
    }

    public static function setStatus(SafeguardingCase $case, string $status, User $by): void
    {
        Sis::assertEnabled();
        $before = ['status' => $case->status];
        $case->update(['status' => $status, 'closed_on' => $status === 'closed' ? Carbon::today()->toDateString() : null]);
        SisAudit::record('safeguarding.status', $case, $before, ['status' => $status], 'ui', $by);
    }

    /**
     * Full export of one case. Needs sis_safeguarding.edit and a reason. The export is audited with the reason.
     *
     * @return array<string, mixed>
     */
    public static function export(SafeguardingCase $case, string $reason, User $by): array
    {
        Sis::assertEnabled();
        if (! $by->can('sis_safeguarding.edit')) {
            throw new SisRuleException(__('sis_wellbeing.error_export_forbidden'));
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 10) {
            throw new SisRuleException(__('sis_wellbeing.error_export_reason'));
        }

        $case->load(['entries' => fn ($q) => $q->orderBy('occurred_at'), 'lead:id,name']);
        SisAudit::record('safeguarding.export', $case, null, ['reason' => $reason], 'ui', $by);

        return [
            'ref' => $case->ref_no, 'category' => $case->category, 'status' => $case->status, 'openedOn' => $case->opened_on?->toDateString(),
            'lead' => $case->lead?->name, 'summary' => $case->summary,
            'entries' => $case->entries->map(fn (SafeguardingEntry $e) => [
                'kind' => $e->kind, 'occurredAt' => $e->occurred_at?->toDateTimeString(), 'body' => $e->body, 'reviewOn' => $e->review_on?->toDateString(),
            ])->values()->all(),
            'exportedBy' => $by->name, 'reason' => $reason,
        ];
    }
}
