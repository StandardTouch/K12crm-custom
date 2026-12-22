<?php

namespace App\Services\Payments;

use App\Models\Payment;

class NullRefundGateway implements RefundGateway
{
    public function refund(Payment $payment, int $amountMinor): array
    {
        return ['ok' => false, 'reference' => null, 'error' => 'configuration_pending'];
    }
}
