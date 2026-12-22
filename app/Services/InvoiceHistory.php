<?php

namespace App\Services;

use App\Models\BankTransaction;
use App\Models\Installment;
use App\Models\Invoice;
use App\Models\InvoiceStatusHistory;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class InvoiceHistory
{
    public static function record(Model $subject, string $field, ?string $from, ?string $to, ?string $reason = null, ?int $userId = null): void
    {
        if ($from === $to) {
            return;
        }

        $type = match (true) {
            $subject instanceof Invoice => 'invoice',
            $subject instanceof Payment => 'payment',
            $subject instanceof Installment => 'installment',
            $subject instanceof BankTransaction => 'bank_transaction',
        };

        InvoiceStatusHistory::create([
            // From the subject, so it never depends on the current tenant.
            'school_id' => $subject->school_id,
            'invoice_id' => $subject instanceof Invoice ? $subject->id : $subject->invoice_id,
            'subject_type' => $type,
            'subject_id' => $subject->getKey(),
            'field' => $field,
            'from_value' => $from,
            'to_value' => $to,
            'reason' => $reason ? Str::limit($reason, 250, '') : null,
            'user_id' => $userId ?? auth('web')->id(),
        ]);
    }
}
