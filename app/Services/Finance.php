<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\Payments\PaymentGateway;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Invoices with VAT (school setting), and payments with an idempotency key.
 */
class Finance
{
    /** What the offer will cost, worked out by the invoice builder so it matches the invoice. */
    public static function quote(Application $app): array
    {
        $school = Tenant::school();
        $quote = InvoiceBuilder::quote([
            'fee_item_ids' => InvoiceBuilder::defaultItemIds($app->grade_id, $app->academic_year),
            'discount_rule_ids' => $app->student ? InvoiceBuilder::suggestedRuleIds($app->student) : [],
        ]);
        $deposit = Deposits::ruleFor($app->grade_id)?->amount_minor;

        return [
            'lines' => collect($quote['lines'])->where('status', 'applied')
                ->map(fn ($l) => ['description' => $l['description'], 'amount' => $school->formatMoney($l['amount_minor'])])->values()->all(),
            'subtotal' => $school->formatMoney($quote['totals']['subtotal']),
            'vat' => $school->formatMoney($quote['totals']['vat']),
            'total' => $school->formatMoney($quote['totals']['total']),
            'total_minor' => $quote['totals']['total'],
            'deposit' => $deposit ? $school->formatMoney($deposit) : null,
        ];
    }

    /** The application's one fee invoice, creating it if needed. Null when there is nothing to charge. */
    public static function invoiceFor(Application $app): ?Invoice
    {
        if ($existing = self::feeInvoice($app)) {
            return $existing;
        }

        $ids = InvoiceBuilder::defaultItemIds($app->grade_id, $app->academic_year);
        if (! $ids) {
            return null;
        }

        try {
            return InvoiceBuilder::issue([
                'student' => $app->student,
                'application' => $app,
                'academic_year' => $app->academic_year,
                'fee_item_ids' => $ids,
                'discount_rule_ids' => InvoiceBuilder::suggestedRuleIds($app->student),
            ], auth('web')->id());
        } catch (UniqueConstraintViolationException $e) {
            return self::feeInvoice($app) ?? throw $e;
        }
    }

    private static function feeInvoice(Application $app): ?Invoice
    {
        return Invoice::where('application_id', $app->id)->where('kind', Invoice::KIND_FEE)->first();
    }

    /** Money received on the invoice, less what was refunded. */
    public static function paidNet(Invoice $invoice): int
    {
        return (int) $invoice->payments()->whereIn('status', Payment::COUNTED)->sum(DB::raw('amount_minor - refunded_minor'));
    }

    /**
     * Sets the status from payments, credit notes and refunds. The event names what caused it and is the
     * automation idempotency key, so it must not contain the time.
     */
    public static function recalculate(Invoice $invoice, string $event, ?string $reason = null, ?int $userId = null): Invoice
    {
        $invoice->refresh();
        $net = self::paidNet($invoice);
        $refunded = (int) $invoice->refunds()->sum('amount_minor');
        $balance = max(0, $invoice->total_minor - $net - CreditNotes::creditedTotal($invoice));

        $new = match (true) {
            $refunded > 0 && $net === 0 => 'Refunded',
            $balance === 0 => 'Paid',
            $refunded > 0 => 'PartiallyRefunded',
            default => 'Unpaid',
        };
        $old = $invoice->status;

        if ($new !== $old) {
            $invoice->update(['status' => $new]);
            InvoiceHistory::record($invoice, 'status', $old, $new, $reason, $userId);
        }
        if ($new === 'Paid' && $old !== 'Paid') {
            // After the outermost commit (bank matching wraps this), and only on the call that marks it Paid.
            DB::afterCommit(fn () => AdmissionsFlow::afterInvoicePaid($invoice->fresh()));
            Deposits::markPaid($invoice);
            Deposits::applyPaidDeposit($invoice);
            Automation::fire('payment.received', $invoice, ['event' => $event]);
        }

        return $invoice;
    }

    /**
     * Records a payment once. The idempotency key covers invoice, amount and reference, so a repeated gateway
     * return records one payment only. A repeat returns the existing row (wasRecentlyCreated is false).
     *
     * @param  array{idempotency_key?: string, paid_at?: mixed, gateway_payment_id?: ?string}  $extra
     */
    public static function recordPayment(Invoice $invoice, int $amountMinor, string $method, string $reference, array $extra = []): Payment
    {
        return DB::transaction(function () use ($invoice, $amountMinor, $method, $reference, $extra) {
            Invoice::whereKey($invoice->id)->lockForUpdate()->first();
            $key = $extra['idempotency_key'] ?? 'pay:'.$invoice->id.':'.$amountMinor.':'.$reference;
            $find = fn () => Payment::where('school_id', $invoice->school_id)->where('idempotency_key', $key);

            if ($existing = $find()->first()) {
                return $existing;
            }

            try {
                $payment = Payment::create([
                    'school_id' => $invoice->school_id,
                    'invoice_id' => $invoice->id,
                    'amount_minor' => $amountMinor,
                    'method' => $method,
                    'reference' => $reference,
                    'idempotency_key' => $key,
                    'status' => 'Succeeded',
                    'paid_at' => $extra['paid_at'] ?? now(),
                    'gateway_payment_id' => $extra['gateway_payment_id'] ?? null,
                ]);
            } catch (UniqueConstraintViolationException) {
                return $find()->firstOrFail();
            }

            InvoiceHistory::record($payment, 'status', null, 'Succeeded');
            InstalmentPayments::sync($invoice);
            self::recalculate($invoice, $key);

            return $payment;
        });
    }

    /** Sets the date a single invoice is due. Instalment plans keep their own dates. */
    public static function setDueDate(Invoice $invoice, string $date, ?string $reason = null): Invoice
    {
        $old = $invoice->due_on?->toDateString();
        $invoice->update(['due_on' => $date]);
        InvoiceHistory::record($invoice, 'due_on', $old, $invoice->due_on->toDateString(), $reason);

        return $invoice;
    }

    /** Refunds all or part of a payment. A card payment goes back through the payment provider. */
    public static function refund(Payment $payment, ?int $amountMinor = null, ?string $reason = null, ?int $userId = null, ?string $requestKey = null): Refund
    {
        return DB::transaction(function () use ($payment, $amountMinor, $reason, $userId, $requestKey) {
            Invoice::whereKey($payment->invoice_id)->lockForUpdate()->first();
            $p = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $key = 'refund:'.$p->id.':'.($requestKey ?? (string) Str::uuid());

            if ($existing = Refund::where('school_id', $p->school_id)->where('idempotency_key', $key)->first()) {
                return $existing;
            }
            if (! in_array($p->status, Payment::REFUNDABLE, true)) {
                throw ValidationException::withMessages(['refund' => __('finance.refund_not_allowed')]);
            }
            $invoice = $p->invoice;
            $remaining = $p->remainingRefundable();
            $amount = $amountMinor ?? $remaining;
            if ($amount < 1 || $amount > $remaining) {
                throw ValidationException::withMessages(['amount' => __('finance.refund_too_much', ['amount' => Money::format($remaining, $invoice->currency)])]);
            }
            Deposits::guardRefund($p);

            $channel = 'manual';
            $gatewayReference = null;
            if ($p->gateway_payment_id) {
                $res = PaymentGateway::refunder()->refund($p, $amount);
                if (! $res['ok']) {
                    throw ValidationException::withMessages(['refund' => $res['error'] === 'configuration_pending'
                        ? __('finance.refund_config_pending')
                        : __('finance.refund_gateway_failed', ['error' => $res['error']])]);
                }
                $channel = 'gateway';
                $gatewayReference = $res['reference'];
            }

            $userId ??= auth('web')->id();
            $refund = Refund::create([
                'school_id' => $p->school_id, 'invoice_id' => $p->invoice_id, 'payment_id' => $p->id, 'amount_minor' => $amount,
                'reason' => (string) $reason, 'channel' => $channel, 'gateway_reference' => $gatewayReference,
                'idempotency_key' => $key, 'user_id' => $userId, 'refunded_at' => now(),
            ]);

            $old = $p->status;
            $refunded = $p->refunded_minor + $amount;
            $new = $refunded >= $p->amount_minor ? 'Refunded' : 'PartiallyRefunded';
            $p->update(['refunded_minor' => $refunded, 'status' => $new]);
            InvoiceHistory::record($p, 'status', $old, $new, $reason, $userId);
            InstalmentPayments::sync($invoice);
            self::recalculate($invoice, 'refund:'.$refund->id, $reason, $userId);
            Activities::log($invoice->application ?? $invoice->student, 'system', 'Refund of '.Money::format($amount, $invoice->currency).' on '.$invoice->number.($reason ? ': '.$reason : ''), $userId);
            $payment->refresh();

            return $refund;
        });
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
        $received = self::paidNet($invoice);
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
