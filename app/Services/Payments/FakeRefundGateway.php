<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Support\Str;

class FakeRefundGateway implements RefundGateway
{
    public function refund(Payment $payment, int $amountMinor): array
    {
        return ['ok' => true, 'reference' => 'FAKE-RF-'.Str::upper(Str::random(10)), 'error' => null];
    }
}
