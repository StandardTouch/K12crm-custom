<?php

namespace App\Services;

use App\Models\Application;
use App\Models\FeeItem;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Payment;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Invoices with VAT (school setting), and payments with an idempotency reference.
 */
class Finance
{
    /** The fee items billed to an application. */
    public static function feeItemsFor(Application $app)
    {
        return FeeItem::orderBy('id')->get();
    }

    /** What the offer will cost, worked out the same way as the invoice. Amounts in the currency's own decimals. */
    public static function quote(Application $app): array
    {
        $school = Tenant::school();
        $items = self::feeItemsFor($app);
        $subtotal = (int) $items->sum('amount_minor');
        $vat = (int) round($subtotal * $school->vat_basis_points / 10000);
        $deposit = Deposits::ruleFor($app->grade_id)?->amount_minor;

        return [
            'lines' => $items->map(fn ($i) => ['description' => $i->name, 'amount' => $school->formatMoney($i->amount_minor)])->values()->all(),
            'subtotal' => $school->formatMoney($subtotal),
            'vat' => $school->formatMoney($vat),
            'total' => $school->formatMoney($subtotal + $vat),
            'total_minor' => $subtotal + $vat,
            'deposit' => $deposit ? $school->formatMoney($deposit) : null,
        ];
    }

    public static function invoiceFor(Application $app): Invoice
    {
        $school = Tenant::school();
        $items = self::feeItemsFor($app);

        return DB::transaction(function () use ($app, $school, $items) {
            $subtotal = $items->sum('amount_minor');
            $vatRate = $school->vat_basis_points;
            $vat = (int) round($subtotal * $vatRate / 10000);

            $invoice = Invoice::create([
                'application_id' => $app->id,
                'number' => Sequences::next('INV'),
                'currency' => $school->currency,
                'subtotal_minor' => $subtotal,
                'vat_minor' => $vat,
                'total_minor' => $subtotal + $vat,
                'status' => 'Unpaid',
                'issued_at' => now(),
                'due_on' => now()->addDays(PaymentReminders::TERM_DAYS)->toDateString(),
            ]);

            foreach ($items as $item) {
                InvoiceLine::create(['invoice_id' => $invoice->id, 'description' => $item->name, 'amount_minor' => $item->amount_minor]);
            }

            // A paid deposit is credited to the first fee invoice issued after it.
            Deposits::creditTo($invoice, $app);

            return $invoice->refresh();
        });
    }

    /**
     * Records a payment. The reference is the idempotency key, so a repeated
     * gateway webhook records one payment only.
     */
    public static function recordPayment(Invoice $invoice, int $amountMinor, string $method, string $reference): Payment
    {
        return DB::transaction(function () use ($invoice, $amountMinor, $method, $reference) {
            // Repeats are matched within the invoice only. The same bank reference on another invoice is a new payment.
            $existing = Payment::where('invoice_id', $invoice->id)->where('reference', $reference)->first();
            if ($existing) {
                return $existing;
            }

            $payment = Payment::create([
                'invoice_id' => $invoice->id,
                'amount_minor' => $amountMinor,
                'method' => $method,
                'reference' => $reference,
                'status' => 'Succeeded',
                'paid_at' => now(),
            ]);

            InstalmentPayments::sync($invoice);

            $paid = $invoice->payments()->where('status', 'Succeeded')->sum('amount_minor');
            if ($paid >= $invoice->total_minor) {
                $invoice->update(['status' => 'Paid']);
                // After the outermost commit (bank matching wraps this), and only on the call that marks it Paid.
                DB::afterCommit(fn () => AdmissionsFlow::afterInvoicePaid($invoice->fresh()));
                Deposits::markPaid($invoice);
                Automation::fire('payment.received', $invoice, ['event' => $reference]);
            }

            return $payment;
        });
    }

    /** Sets the date a single invoice is due. Instalment plans keep their own dates. */
    public static function setDueDate(Invoice $invoice, string $date): Invoice
    {
        $invoice->update(['due_on' => $date]);

        return $invoice;
    }

    public static function refund(Payment $payment): Payment
    {
        Deposits::guardRefund($payment);
        $payment->update(['status' => 'Refunded']);
        $payment->invoice->update(['status' => 'Refunded']);
        InstalmentPayments::sync($payment->invoice);

        return $payment;
    }

    /** What the parent pays now: the open balance after payments and credit notes, or only the next instalment when a plan exists. Never negative. */
    public static function balanceDue(Invoice $invoice): int
    {
        $outstanding = CreditNotes::balance($invoice);
        if ($outstanding <= 0) {
            return 0;
        }
        $plan = $invoice->installments()->get();
        if ($plan->isEmpty()) {
            return $outstanding;
        }
        $received = (int) $invoice->payments()->where('status', 'Succeeded')->sum('amount_minor');
        $covered = 0;
        foreach ($plan as $i) {
            $covered += (int) $i->amount_minor;
            if ($received < $covered) {
                return min($covered - $received, $outstanding);
            }
        }

        return $outstanding;
    }
}
