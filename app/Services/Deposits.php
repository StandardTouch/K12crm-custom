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
        $rule = self::ruleFor($app->grade_id);
        if (! $rule || $rule->amount_minor <= 0) {
            return null;
        }

        $school = Tenant::school();
        $label = $rule->refundable ? 'Deposit (refundable)' : 'Deposit (non-refundable)';
        $vat = (int) round($rule->amount_minor * $school->vat_basis_points / 10000);
        $invoice = Invoice::create([
            'application_id' => $app->id, 'number' => Sequences::next('INV'), 'currency' => $school->currency,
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
     * Credits a paid, not yet used deposit to a fee invoice. Adds a negative line and lowers the total.
     * The credit never takes an invoice below zero.
     */
    public static function creditTo(Invoice $invoice, Application $app): int
    {
        $deposit = Deposit::where('application_id', $app->id)->where('status', 'Paid')->orderBy('id')->first();
        if (! $deposit || $deposit->invoice_id === $invoice->id) {
            return 0;
        }

        $available = $deposit->amount_minor - $deposit->applied_minor;
        $credit = min($available, max(0, $invoice->total_minor));
        if ($credit <= 0) {
            return 0;
        }

        InvoiceLine::create(['invoice_id' => $invoice->id, 'description' => 'Deposit credit', 'amount_minor' => -$credit]);
        $invoice->update(['total_minor' => $invoice->total_minor - $credit]);
        $deposit->update([
            'applied_minor' => $deposit->applied_minor + $credit,
            'status' => $deposit->applied_minor + $credit >= $deposit->amount_minor ? 'Applied' : 'Paid',
        ]);

        return $credit;
    }

    /** A non-refundable deposit cannot be refunded. Called before any refund. */
    public static function guardRefund(Payment $payment): void
    {
        $deposit = Deposit::where('invoice_id', $payment->invoice_id)->first();
        if ($deposit && ! $deposit->refundable) {
            throw ValidationException::withMessages(['refund' => 'This deposit is non-refundable.']);
        }
    }
}
