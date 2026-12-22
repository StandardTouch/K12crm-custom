<?php

namespace App\Services;

use App\Models\Message;
use App\Models\Payment;
use App\Support\Money;

class PaymentReceipts
{
    /** Emails a receipt for one payment. Returns true when a receipt is queued or already sent. */
    public static function email(Payment $payment): bool
    {
        $invoice = $payment->invoice;
        $to = $invoice->application?->family?->primary_email;
        if (blank($to)) {
            return false;
        }

        // One receipt per payment, so each part payment gets its own.
        $key = 'receipt:payment:'.$payment->id;
        if (Message::where('idempotency_key', $key)->exists()) {
            return true;
        }

        $msg = Messaging::send(
            'email',
            $invoice,
            $to,
            __('payments.receipt_subject', ['number' => $invoice->number]),
            __('payments.receipt_body', ['amount' => Money::format((int) $payment->amount_minor, $invoice->currency), 'number' => $invoice->number]),
            $key,
            purpose: Messaging::TRANSACTIONAL
        );

        return $msg !== null && in_array($msg->status, ['Sent', 'Queued'], true);
    }
}
