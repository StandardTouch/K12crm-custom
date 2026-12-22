<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The one Enrol action, the automatic move when fees are paid, and the warnings shown before approval. */
class AdmissionsFlow
{
    public const OPEN_INVOICE_STATUSES = ['Unpaid', 'PartiallyRefunded', 'Partly paid', 'Overdue'];

    public const ENROLLABLE = ['Offer Accepted', 'Payment Pending', 'Registration Pending'];

    private const MAX_DEPTH = 6;

    /** Shortest run of allowed moves from one stage to another, never through an ended stage. @return list<string>|null */
    public static function pathTo(string $from, string $target): ?array
    {
        $transitions = AdmissionStages::transitions();
        $blocked = array_merge(AdmissionStages::endKeys(), ['Correction requested']);
        $queue = [[$from, []]];
        $seen = [$from => true];
        while ($queue) {
            [$stage, $path] = array_shift($queue);
            if (count($path) >= self::MAX_DEPTH) {
                continue;
            }
            foreach ($transitions[$stage] ?? [] as $next) {
                if (isset($seen[$next]) || ($next !== $target && in_array($next, $blocked, true))) {
                    continue;
                }
                if ($next === $target) {
                    return array_merge($path, [$next]);
                }
                $seen[$next] = true;
                $queue[] = [$next, array_merge($path, [$next])];
            }
        }

        return null;
    }

    /** Invoices with money still owed. A fully credited invoice is not open. */
    public static function unpaidInvoices(Application $a)
    {
        return $a->invoices()->whereIn('status', self::OPEN_INVOICE_STATUSES)->get()
            ->filter(fn (Invoice $i) => CreditNotes::balance($i) > 0)->values();
    }

    public static function enrol(Application $application, User $user, ?int $sectionId, ?string $overrideReason): Application
    {
        $a = DB::transaction(function () use ($application, $user, $sectionId, $overrideReason) {
            // Two clicks wait for each other; the second finds the student already enrolled.
            $a = Application::whereKey($application->id)->lockForUpdate()->firstOrFail();
            $path = in_array($a->stage, self::ENROLLABLE, true) ? self::pathTo($a->stage, 'Enrolled') : null;
            if ($path === null) {
                throw ValidationException::withMessages(['stage' => __('admissions_flow.cannot_enrol_from', ['stage' => $a->stage])]);
            }
            if (self::unpaidInvoices($a)->isNotEmpty()) {
                throw ValidationException::withMessages(['payment' => __('admissions_flow.unpaid')]);
            }
            $open = RegistrationChecklist::openRequired($a);
            if ($open && mb_strlen(trim((string) $overrideReason)) < 10) {
                throw ValidationException::withMessages(['override_reason' => __('admissions_flow.checklist_open', ['items' => implode(', ', $open)])]);
            }
            $reason = __('admissions_flow.enrol_reason', [], 'en')
                .($open ? ' '.__('admissions_flow.enrol_override', ['items' => implode(', ', $open), 'reason' => trim((string) $overrideReason)], 'en') : '');

            foreach ($path as $stage) {
                $a = Pipeline::move($a, $stage, $user->id, $reason, false, [
                    'quiet' => $stage !== 'Enrolled', 'section_id' => $stage === 'Enrolled' ? $sectionId : null,
                ]);
            }

            return $a;
        });
        SisExport::run($a);

        return $a;
    }

    /** Moves to Registration Pending once nothing is owed. Safe to call twice. */
    public static function afterInvoicePaid(Invoice $invoice): void
    {
        $a = $invoice->application;
        if (! $a || ! in_array($a->stage, ['Offer Accepted', 'Payment Pending'], true) || self::unpaidInvoices($a)->isNotEmpty()) {
            return;
        }
        $path = self::pathTo($a->stage, 'Registration Pending');
        if ($path === null) {
            return;
        }
        foreach ($path as $stage) {
            $a = Pipeline::move($a, $stage, null, __('admissions_flow.fees_paid_reason', [], 'en'), true, ['quiet' => $stage !== 'Registration Pending']);
        }
    }

    /** @return list<array{key: string, text: string}> */
    public static function approvalWarnings(Application $a): array
    {
        $keys = [];
        if (! $a->reviews()->whereNotNull('recommendation')->exists()) {
            $keys[] = 'no_reviews';
        }
        if (ApplicationForms::missingRequired($a)) {
            $keys[] = 'missing_fields';
        }
        if ($a->documents()->where('status', '!=', 'Verified')->exists()) {
            $keys[] = 'documents_open';
        }

        return array_map(fn ($k) => ['key' => $k, 'text' => __('admissions_flow.warn_'.$k)], $keys);
    }
}
