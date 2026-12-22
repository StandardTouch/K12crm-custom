<?php

namespace App\Services;

use App\Models\DiscountRule;
use App\Models\FeeItem;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Student;
use App\Support\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Builds invoices from chosen fee items, extra lines and discount rules. All amounts are integer minor units.
 * VAT is charged on taxable lines only. Discounts that need approval are stored as pending lines and are
 * left out of the totals until a second person approves them.
 */
class InvoiceBuilder
{
    /** Mandatory, active, priced items for a grade and year. */
    public static function defaultItemIds(?int $gradeId, ?int $year): array
    {
        return FeeItem::forGradeAndYear($gradeId, $year)->where('is_mandatory', true)->where('amount_minor', '>', 0)->pluck('id')->all();
    }

    /** Only the sibling rule is suggested. Staff and scholarship rules are always chosen by a person. */
    public static function suggestedRuleIds(Student $student): array
    {
        [, $rule] = Fees::siblingDiscount($student);

        return $rule ? [$rule->id] : [];
    }

    /**
     * @param  array{fee_item_ids?: int[], extra_lines?: array, discount_rule_ids?: int[]}  $in
     * @return array{lines: array, totals: array}
     */
    public static function quote(array $in): array
    {
        $lines = [];
        $items = FeeItem::whereIn('id', $in['fee_item_ids'] ?? [])->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        foreach ($items as $item) {
            $lines[] = ['kind' => 'fee', 'fee_item_id' => $item->id, 'description' => $item->name, 'amount_minor' => (int) $item->amount_minor,
                'taxable' => (bool) $item->taxable, 'status' => 'applied'];
        }
        foreach ($in['extra_lines'] ?? [] as $extra) {
            $lines[] = ['kind' => 'fee', 'description' => $extra['description'], 'amount_minor' => (int) $extra['amount_minor'],
                'taxable' => (bool) ($extra['taxable'] ?? true), 'status' => 'applied'];
        }

        $gross = [1 => 0, 0 => 0];
        foreach ($lines as $line) {
            $gross[(int) $line['taxable']] += $line['amount_minor'];
        }

        // Discounts add up on the gross, never compound, and never take it below zero.
        $used = [1 => 0, 0 => 0];
        $rules = DiscountRule::whereIn('id', $in['discount_rule_ids'] ?? [])->where('is_active', true)->orderBy('id')->get();
        foreach ($rules as $rule) {
            foreach ([1, 0] as $taxable) {
                $amount = min(Fees::applyPercent($gross[$taxable], (int) $rule->percent_bp), $gross[$taxable] - $used[$taxable]);
                if ($amount <= 0) {
                    continue;
                }
                $used[$taxable] += $amount;
                $lines[] = ['kind' => 'discount', 'discount_rule_id' => $rule->id, 'description' => $rule->label, 'amount_minor' => -$amount,
                    'taxable' => (bool) $taxable, 'status' => $rule->needs_approval ? 'pending' : 'applied'];
            }
        }

        return ['lines' => $lines, 'totals' => self::totals($lines)];
    }

    /**
     * Totals from applied lines. A deposit credit line is negative and carries its own VAT part, which comes
     * off the VAT, the same way Deposits::creditTo records it.
     */
    public static function totals(iterable $lines): array
    {
        $lines = collect($lines)->map(fn ($l) => $l instanceof InvoiceLine ? $l->getAttributes() : $l);
        $applied = $lines->filter(fn ($l) => ($l['status'] ?? 'applied') === 'applied');
        $credits = $applied->filter(fn ($l) => ($l['kind'] ?? 'fee') === 'deposit_credit');
        $base = $applied->filter(fn ($l) => ($l['kind'] ?? 'fee') !== 'deposit_credit');

        $taxableNet = (int) $base->filter(fn ($l) => (bool) ($l['taxable'] ?? true))->sum('amount_minor');
        $bp = (int) Tenant::school()->vat_basis_points;
        $vat = max(0, (int) round($taxableNet * $bp / 10000, 0, PHP_ROUND_HALF_UP) - (int) $credits->sum(fn ($l) => (int) ($l['vat_minor'] ?? 0)));
        $subtotal = (int) $applied->sum('amount_minor');

        return [
            'subtotal' => $subtotal,
            'discount' => -(int) $base->filter(fn ($l) => ($l['kind'] ?? 'fee') === 'discount')->sum('amount_minor'),
            'vat' => $vat,
            'credit' => (int) $credits->sum(fn ($l) => (int) $l['amount_minor'] - (int) ($l['vat_minor'] ?? 0)),
            'total' => $subtotal + $vat,
            'pending_discount' => -(int) $lines->filter(fn ($l) => ($l['status'] ?? '') === 'pending')->sum('amount_minor'),
        ];
    }

    /** VAT per line for the PDF. Any rounding difference goes on the largest taxable line. */
    public static function allocateVat(Collection $lines, int $vatMinor, int $bp): array
    {
        $out = [];
        $largest = null;
        $sum = 0;
        foreach ($lines as $line) {
            if ($line->kind === 'deposit_credit') {
                $out[$line->id] = -(int) $line->vat_minor;
            } elseif ($line->taxable) {
                $out[$line->id] = (int) round($line->amount_minor * $bp / 10000, 0, PHP_ROUND_HALF_UP);
                if (! $largest || abs($line->amount_minor) > abs($largest->amount_minor)) {
                    $largest = $line;
                }
            } else {
                $out[$line->id] = 0;
            }
            $sum += $out[$line->id];
        }
        if ($largest) {
            $out[$largest->id] += $vatMinor - $sum;
        }

        return $out;
    }

    /**
     * Issues an invoice. With a source key, a retry returns the invoice already made for it.
     *
     * @param  array  $in  student, application?, kind?, academic_year?, due_on?, fee_item_ids, extra_lines, discount_rule_ids
     */
    public static function issue(array $in, ?int $userId, ?string $sourceKey = null): Invoice
    {
        return DB::transaction(function () use ($in, $userId, $sourceKey) {
            if ($sourceKey && ($existing = Invoice::where('source_key', $sourceKey)->lockForUpdate()->first())) {
                return $existing;
            }

            $student = $in['student'];
            $application = $in['application'] ?? null;
            $kind = $in['kind'] ?? Invoice::KIND_FEE;
            $quote = self::quote($in);

            if (collect($quote['lines'])->where('kind', 'fee')->sum('amount_minor') <= 0) {
                throw ValidationException::withMessages(['items' => __('finance.nothing_to_invoice')]);
            }
            if ($application && $kind === Invoice::KIND_FEE
                && ($dup = Invoice::where('application_id', $application->id)->where('kind', Invoice::KIND_FEE)->first())) {
                throw ValidationException::withMessages(['items' => __('finance.invoice_exists', ['number' => $dup->number])]);
            }

            $school = Tenant::school();
            $invoice = Invoice::create([
                'application_id' => $application?->id,
                'student_id' => $student->id,
                'family_id' => $student->family_id,
                'kind' => $kind,
                'academic_year' => $in['academic_year'] ?? $application?->academic_year,
                'source_key' => $sourceKey,
                'number' => Sequences::next('INV'),
                'currency' => $school->currency,
                'subtotal_minor' => $quote['totals']['subtotal'],
                'vat_minor' => $quote['totals']['vat'],
                'total_minor' => $quote['totals']['total'],
                'status' => 'Unpaid',
                'issued_at' => now(),
                'due_on' => $in['due_on'] ?? now($school->timezone)->addDays(PaymentReminders::TERM_DAYS)->toDateString(),
            ]);

            foreach ($quote['lines'] as $line) {
                InvoiceLine::create($line + ['invoice_id' => $invoice->id]);
            }
            InvoiceHistory::record($invoice, 'status', null, 'Unpaid', null, $userId);

            // A deposit that is already paid comes off a fee invoice.
            Deposits::creditTo($invoice);
            $invoice->refresh();
            if ($invoice->total_minor === 0) {
                Finance::recalculate($invoice, 'issued:'.$invoice->id, null, $userId);
            }

            return $invoice->refresh();
        });
    }

    public static function approveDiscount(Invoice $invoice, InvoiceLine $line, int $userId): void
    {
        DB::transaction(function () use ($invoice, $line, $userId) {
            $inv = Invoice::lockForUpdate()->findOrFail($invoice->id);
            $line = self::pendingDiscount($inv, $line);
            abort_unless($inv->status === 'Unpaid', 422, __('finance.discount_not_unpaid'));

            $old = (int) $inv->total_minor;
            $line->update(['status' => 'applied', 'decided_by' => $userId, 'decided_at' => now()]);
            $totals = self::totals($inv->lines()->get());
            abort_if($totals['total'] < Finance::paidNet($inv) + CreditNotes::creditedTotal($inv), 422, __('finance.discount_exceeds_balance'));
            $inv->update(['subtotal_minor' => $totals['subtotal'], 'vat_minor' => $totals['vat'], 'total_minor' => $totals['total']]);

            if ($inv->installments()->exists()) {
                Fees::shrinkPlan($inv, $old - $totals['total']);
            }
            InvoiceHistory::record($inv, 'discount', 'pending', 'applied', $line->description, $userId);
            Finance::recalculate($inv, 'discount:'.$line->id, null, $userId);
        });
    }

    public static function rejectDiscount(Invoice $invoice, InvoiceLine $line, int $userId, string $reason): void
    {
        DB::transaction(function () use ($invoice, $line, $userId, $reason) {
            $inv = Invoice::lockForUpdate()->findOrFail($invoice->id);
            $line = self::pendingDiscount($inv, $line);
            $line->update(['status' => 'rejected', 'decided_by' => $userId, 'decided_at' => now(), 'decision_reason' => $reason]);
            InvoiceHistory::record($inv, 'discount', 'pending', 'rejected', $line->description.': '.$reason, $userId);
        });
    }

    private static function pendingDiscount(Invoice $invoice, InvoiceLine $line): InvoiceLine
    {
        $fresh = InvoiceLine::where('invoice_id', $invoice->id)->whereKey($line->id)->first();
        abort_unless($fresh && $fresh->kind === 'discount' && $fresh->status === 'pending', 422, __('finance.discount_not_pending'));

        return $fresh;
    }
}
