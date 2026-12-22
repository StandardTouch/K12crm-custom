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
            'application_id' => $app->id, 'student_id' => $app->student_id, 'academic_year' => $app->academic_year,
            'invoice_id' => $invoice->id, 'amount_minor' => $rule->amount_minor,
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
    public static function creditTo(Invoice $invoice): int
    {
        if ($invoice->kind !== Invoice::KIND_FEE) {
            return 0;
        }
        $deposit = self::usable($invoice->student_id, $invoice->application_id, $invoice->academic_year);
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

        InvoiceLine::create(['invoice_id' => $invoice->id, 'description' => 'Deposit credit', 'amount_minor' => -$creditNet,
            'kind' => 'deposit_credit', 'taxable' => $creditVat > 0, 'vat_minor' => $creditVat]);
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
        if (! in_array($paid->kind, [Invoice::KIND_DEPOSIT, Invoice::KIND_REENROLMENT], true)) {
            return;
        }
        $fee = Invoice::where('kind', Invoice::KIND_FEE)->open()
            ->when($paid->kind === Invoice::KIND_DEPOSIT,
                fn ($q) => $q->where('application_id', $paid->application_id),
                fn ($q) => $q->where('student_id', $paid->student_id)->where('academic_year', $paid->academic_year))
            ->orderBy('id')->lockForUpdate()->first();
        if ($fee) {
            self::creditTo($fee);
        }
    }

    /** A paid deposit for this application, or a re-enrolment deposit for the same student and year. */
    private static function usable(?int $studentId, ?int $applicationId, ?int $year): ?Deposit
    {
        if (! $applicationId && ! ($studentId && $year)) {
            return null;
        }

        return Deposit::where('status', 'Paid')->where(function ($q) use ($studentId, $applicationId, $year) {
            $q->whereRaw('1 = 0');
            if ($applicationId) {
                $q->orWhere('application_id', $applicationId);
            }
            if ($studentId && $year) {
                $q->orWhere(fn ($x) => $x->whereNull('application_id')->where('student_id', $studentId)->where('academic_year', $year));
            }
        })->orderBy('id')->first();
    }

    /** How much of a paid deposit would come off a new fee invoice. */
    public static function availableFor(int $studentId, ?int $applicationId, ?int $year): int
    {
        $deposit = self::usable($studentId, $applicationId, $year);
        $invoice = $deposit ? Invoice::find($deposit->invoice_id) : null;

        return $invoice ? max(0, min((int) $invoice->total_minor, Finance::paidNet($invoice)) - (int) $deposit->applied_minor) : 0;
    }

    /** A non-refundable deposit, or one already taken off the fee invoice, cannot be refunded. */
    public static function guardRefund(Payment $payment): void
    {
        $deposit = Deposit::where('invoice_id', $payment->invoice_id)->first();
        if ($deposit && ! $deposit->refundable) {
            throw ValidationException::withMessages(['refund' => __('finance.deposit_non_refundable')]);
        }
        if ($deposit && $deposit->applied_minor > 0) {
            $number = Invoice::where('kind', Invoice::KIND_FEE)->where('student_id', $deposit->student_id)
                ->where('academic_year', $deposit->academic_year)->value('number');
            throw ValidationException::withMessages(['refund' => __('finance.deposit_credited', ['number' => $number ?? '-'])]);
        }
    }
}
