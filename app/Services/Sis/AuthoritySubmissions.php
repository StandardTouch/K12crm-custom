<?php

namespace App\Services\Sis;

use App\Models\Sis\AuthoritySubmission;
use App\Models\Sis\Enrollment;
use App\Models\User;
use App\Services\Sis\Authorities\AuthorityLayout;
use App\Support\Tenant;
use Illuminate\Support\Str;

/**
 * Authority files (SIS-18): generate the export for one authority, record the reference and the outcome, and
 * reconcile a rejection with a note. The authority status on each enrolment is kept apart from its internal status.
 * Files are written to storage/app/sis-submissions/{school}. Nothing is sent to a government system from here.
 */
class AuthoritySubmissions
{
    /**
     * Writes the file for every active enrolment in the campus that has no missing required field (or the ids given).
     * Students with gaps are left out and counted, so the registrar can fix them and generate again.
     *
     * @param  list<int>|null  $enrollmentIds
     * @return array{submission: AuthoritySubmission, skipped: int}
     */
    public static function generate(string $authority, ?int $campusId, ?array $enrollmentIds, ?User $by): array
    {
        Sis::assertEnabled();
        $layout = AuthorityLayout::for($authority);

        $candidates = Enrollment::with(['student.guardians', 'grade', 'campus', 'placements.section'])
            ->where('status', 'active')
            ->when($campusId, fn ($q) => $q->where('campus_id', $campusId))
            ->when($enrollmentIds !== null, fn ($q) => $q->whereIn('id', $enrollmentIds))
            ->orderBy('id')->get();

        $ready = $candidates->filter(fn (Enrollment $e) => $layout->missing($e) === []);
        $skipped = $candidates->count() - $ready->count();

        $dir = storage_path('app/sis-submissions/'.Tenant::id());
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $path = $dir.'/'.Str::uuid().'.csv';
        $handle = fopen($path, 'w');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $layout->headers());
        foreach ($ready as $enrollment) {
            fputcsv($handle, $layout->row($enrollment));
        }
        fclose($handle);

        $submission = AuthoritySubmission::create([
            'campus_id' => $campusId,
            'authority' => $authority,
            'format_version' => $layout->formatVersion(),
            'file_path' => $path,
            'row_count' => $ready->count(),
            'enrollment_ids' => $ready->pluck('id')->values()->all(),
            'status' => 'pending',
            'created_by' => $by?->id,
            'is_demo' => false,
        ]);

        SisAudit::record('authority.generate', $submission, null, ['authority' => $authority, 'rows' => $ready->count(), 'skipped' => $skipped], 'ui', $by);

        return ['submission' => $submission, 'skipped' => $skipped];
    }

    /**
     * Records what the authority answered. Accepted, rejected or needs correction. The reference and outcome are kept
     * on the submission and on each enrolment's authority fields. Internal status is not changed.
     */
    public static function recordOutcome(AuthoritySubmission $submission, string $status, ?string $ref, ?string $outcome, ?string $discrepancy, ?User $by): AuthoritySubmission
    {
        Sis::assertEnabled();
        if (! in_array($status, AuthoritySubmission::STATUSES, true) || $status === 'pending') {
            throw new SisRuleException(__('sis_registrar.error_status'));
        }

        $submission->forceFill([
            'status' => $status,
            'ref' => $ref ?: $submission->ref,
            'outcome' => $outcome,
            'discrepancy' => $discrepancy,
            'submitted_at' => $submission->submitted_at ?? now(),
        ])->save();

        Enrollment::whereIn('id', $submission->enrollment_ids ?? [])->update([
            'authority_status' => $status,
            'authority_ref' => $ref ?: $submission->ref,
        ]);

        SisAudit::record('authority.outcome', $submission, null, ['status' => $status, 'ref' => $ref], 'ui', $by);

        return $submission->refresh();
    }

    /** A rejected or corrected file gets a reconciliation note: what was fixed and what happens next. */
    public static function reconcile(AuthoritySubmission $submission, string $note, User $by): AuthoritySubmission
    {
        Sis::assertEnabled();
        if (! in_array($submission->status, ['rejected', 'needs_correction'], true)) {
            throw new SisRuleException(__('sis_registrar.error_not_rejected'));
        }
        $submission->forceFill(['reconciliation_note' => $note, 'reconciled_by' => $by->id, 'reconciled_at' => now()])->save();

        SisAudit::record('authority.reconcile', $submission, null, ['note' => $note], 'ui', $by);

        return $submission->refresh();
    }
}
