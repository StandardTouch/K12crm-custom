<?php

namespace App\Services;

use App\Models\CreditNote;
use App\Models\Invoice;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Credit notes (CN-YY-NNNNNN). A credit note reverses part of an invoice, with VAT at the school's
 * rate. The invoice itself is never edited: its balance is worked out from the payments and the
 * credit notes against it.
 */
class CreditNotes
{
    /** @param list<array{description: string, amount_minor: int}> $lines */
    public static function issue(Invoice $invoice, string $reason, array $lines, ?int $userId): CreditNote
    {
        $lines = array_values(array_filter($lines, fn ($l) => $l['amount_minor'] > 0 && trim($l['description']) !== ''));
        if (! $lines) {
            throw ValidationException::withMessages(['lines' => 'Add at least one line with an amount.']);
        }

        $subtotal = array_sum(array_column($lines, 'amount_minor'));
        $vat = (int) round($subtotal * Tenant::school()->vat_basis_points / 10000);
        $total = $subtotal + $vat;

        $remaining = $invoice->total_minor - self::creditedTotal($invoice);
        if ($total > $remaining) {
            throw ValidationException::withMessages(['lines' => 'The credit is more than the invoice still allows ('
                .Money::format($remaining, Tenant::school()->currency).' left).']);
        }

        return DB::transaction(function () use ($invoice, $reason, $lines, $subtotal, $vat, $total, $userId) {
            Invoice::whereKey($invoice->id)->lockForUpdate()->first();
            $note = CreditNote::create([
                'invoice_id' => $invoice->id, 'number' => Sequences::next('CN'), 'reason' => $reason,
                'subtotal_minor' => $subtotal, 'vat_minor' => $vat, 'total_minor' => $total,
                'issued_by' => $userId, 'issued_at' => now(),
            ]);
            foreach ($lines as $line) {
                $note->lines()->create(['description' => $line['description'], 'amount_minor' => $line['amount_minor']]);
            }
            Activities::log($invoice->application ?? $invoice->student, 'system', "Credit note {$note->number} issued against {$invoice->number}: {$reason}", $userId);
            if ($invoice->installments()->exists()) {
                Fees::shrinkPlan($invoice, $total);
            }
            Finance::recalculate($invoice, 'credit:'.$note->number, $reason, $userId);

            return $note;
        });
    }

    public static function creditedTotal(Invoice $invoice): int
    {
        return (int) CreditNote::where('invoice_id', $invoice->id)->sum('total_minor');
    }

    /** What the family still owes on the invoice: total, less payments, less credit notes. Never negative. */
    public static function balance(Invoice $invoice): int
    {
        $paid = Finance::paidNet($invoice);

        return max(0, $invoice->total_minor - $paid - self::creditedTotal($invoice));
    }
}
