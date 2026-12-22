<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Support\Money;

class HyperPayRefundGateway implements RefundGateway
{
    public function __construct(private HyperPay $hp) {}

    public function refund(Payment $payment, int $amountMinor): array
    {
        $currency = $payment->invoice->currency;

        return $this->hp->refund($payment->gateway_payment_id, $amountMinor, $currency, Money::decimals($currency));
    }
}
