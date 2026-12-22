<?php

namespace App\Services;

use App\Models\Invoice;

/**
 * Marks instalments as paid from the money received. Money is applied to instalments in order:
 * an instalment is Paid once the total received covers it and every instalment before it.
 * Run after every payment and refund, so a refund can reopen an instalment.
 */
class InstalmentPayments
{
    public static function sync(Invoice $invoice): void
    {
        $installments = $invoice->installments()->get();
        if ($installments->isEmpty()) {
            return;
        }

        $received = Finance::paidNet($invoice);
        $covered = 0;
        foreach ($installments as $installment) {
            $covered += $installment->amount_minor;
            $isPaid = $received >= $covered;

            $status = $isPaid ? 'Paid' : ($installment->status === 'Paid' ? 'Due' : $installment->status);
            if ($status !== $installment->status) {
                $old = $installment->status;
                $installment->update(['status' => $status]);
                InvoiceHistory::record($installment, 'status', $old, $status);
            }
        }
    }
}
