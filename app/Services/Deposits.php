<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Deposit;
use App\Models\DepositRule;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Payment;
use App\Support\Tenant;
use Illuminate\Validation\ValidationException;

/**
 * Deposit on confirmation. When a parent accepts an offer, the school's deposit for the grade (or the
 * flat deposit) is invoiced on its own. Once that invoice is paid, the deposit is credited to the next
 * fee invoice for the application. A non-refundable deposit cannot be refunded.
 */
class Deposits
{
    /** The deposit rule for a grade: the grade's own rule first, then the all-grades rule. */
    public static function ruleFor(?int $gradeId): ?DepositRule
    {
        $rules = DepositRule::all();

        return ($gradeId ? $rules->firstWhere('grade_id', $gradeId) : null) ?? $rules->firstWhere('grade_id', null);
    }

    /** Creates the deposit invoice on acceptance. Returns null when the school has no deposit for the grade. */
    public static function invoiceOnAcceptance(Application $app): ?Deposit
    {
        if ($existing = Deposit::where('application_id', $app->id)->orderBy('id')->first()) {
            return $existing;
        }

        $rule = self::ruleFor($app->grade_id);
        if (! $rule || $rule->amount_minor <= 0) {
            return null;
        }

        $school = Tenant::school();
        $label = $rule->refundable ? 'Deposit (refundable)' : 'Deposit (non-refundable)';
        $vat = (int) round($rule->amount_minor * $school->vat_basis_points / 10000);
        $invoice = Invoice::create([
            'application_id' => $app->id, 'kind' => Invoice::KIND_DEPOSIT, 'number' => Sequences::next('INV'), 'currency' => $school->currency,
            'subtotal_minor' => $rule->amount_minor, 'vat_minor' => $vat, 'total_minor' => $rule->amount_minor + $vat,
            'status' => 'Unpaid', 'issued_at' => now(),
        ]);
        InvoiceLine::create(['invoice_id' => $invoice->id, 'description' => $label, 'amount_minor' => $rule->amount_minor]);

        return Deposit::create([
            'application_id' => $app->id, 'invoice_id' => $invoice->id, 'amount_minor' => $rule->amount_minor,
            'refundable' => $rule->refundable, 'status' => 'Invoiced',
        ]);
    }

    /** Called when an invoice is paid in full. Marks a deposit invoice as paid. */
    public static function markPaid(Invoice $invoice): void
    {
        Deposit::where('invoice_id', $invoice->id)->where('status', 'Invoiced')
            ->update(['status' => 'Paid', 'paid_at' => now()]);
    }

    /**
     * Credits a paid, not yet used deposit to a fee invoice. The credit includes VAT: subtotal and VAT go down
     * in the deposit's own proportion. The credit never takes an invoice below zero. Returns the gross credit.
     */
    public static function creditTo(Invoice $invoice, Application $app): int
    {
        if ($invoice->kind !== Invoice::KIND_FEE) {
            return 0;
        }
        $deposit = Deposit::where('application_id', $app->id)->where('status', 'Paid')->orderBy('id')->first();
        if (! $deposit || $deposit->invoice_id === $invoice->id) {
            return 0;
        }
        $depositInvoice = Invoice::find($deposit->invoice_id);
        if (! $depositInvoice) {
            return 0;
        }

        $gross = (int) $depositInvoice->total_minor;
        // Only money actually kept can be credited, so a refunded deposit is not.
        $available = min($gross, Finance::paidNet($depositInvoice)) - (int) $deposit->applied_minor;
        $credit = min($available, CreditNotes::balance($invoice));
        if ($credit <= 0) {
            return 0;
        }

        $creditVat = $gross > 0 ? (int) round($credit * $depositInvoice->vat_minor / $gross) : 0;
        $creditVat = min($creditVat, (int) $invoice->vat_minor);
        $creditNet = $credit - $creditVat;

        InvoiceLine::create(['invoice_id' => $invoice->id, 'description' => 'Deposit credit', 'amount_minor' => -$creditNet]);
        $invoice->update([
            'subtotal_minor' => $invoice->subtotal_minor - $creditNet,
            'vat_minor' => $invoice->vat_minor - $creditVat,
            'total_minor' => $invoice->total_minor - $credit,
        ]);
        $applied = $deposit->applied_minor + $credit;
        $deposit->update(['applied_minor' => $applied, 'status' => $applied >= $gross ? 'Applied' : 'Paid']);
        if ($invoice->installments()->exists()) {
            Fees::shrinkPlan($invoice, $credit);
        }
        Finance::recalculate($invoice, 'deposit-credit:'.$deposit->id, 'Deposit credit');

        return $credit;
    }

    /** When a deposit invoice is paid, take it off the open fee invoice if there is one. */
    public static function applyPaidDeposit(Invoice $paid): void
    {
        if ($paid->kind !== Invoice::KIND_DEPOSIT) {
            return;
        }
        $fee = Invoice::where('application_id', $paid->application_id)->where('kind', Invoice::KIND_FEE)->open()->lockForUpdate()->first();
        if ($fee) {
            self::creditTo($fee, $paid->application);
        }
    }

    /** A non-refundable deposit, or one already taken off the fee invoice, cannot be refunded. */
    public static function guardRefund(Payment $payment): void
    {
        $deposit = Deposit::where('invoice_id', $payment->invoice_id)->first();
        if ($deposit && ! $deposit->refundable) {
            throw ValidationException::withMessages(['refund' => __('finance.deposit_non_refundable')]);
        }
        if ($deposit && $deposit->applied_minor > 0) {
            $number = Invoice::where('application_id', $deposit->application_id)->where('kind', Invoice::KIND_FEE)->value('number');
            throw ValidationException::withMessages(['refund' => __('finance.deposit_credited', ['number' => $number ?? '-'])]);
        }
    }
}
