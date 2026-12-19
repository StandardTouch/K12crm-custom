<?php

namespace App\Services;

use App\Models\Payment;
use Illuminate\Support\Facades\DB;

/**
 * Receipt numbers are issued once, on the first receipt, and never change after that.
 */
class Receipts
{
    public static function numberFor(Payment $payment): string
    {
        return DB::transaction(function () use ($payment) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (! $locked->receipt_number) {
                $locked->update(['receipt_number' => Sequences::next('RC')]);
            }

            $payment->receipt_number = $locked->receipt_number;

            return $locked->receipt_number;
        });
    }

    /**
     * VAT contained in a payment, pro rata to the invoice's VAT share.
     */
    public static function vatIncluded(Payment $payment): int
    {
        $invoice = $payment->invoice;
        if ($invoice->total_minor <= 0) {
            return 0;
        }

        return (int) round($payment->amount_minor * $invoice->vat_minor / $invoice->total_minor);
    }
}
