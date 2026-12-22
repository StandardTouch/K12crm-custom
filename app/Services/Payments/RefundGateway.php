<?php

namespace App\Services\Payments;

use App\Models\Payment;

/** Sends a card refund to the school's payment provider. Resolved by PaymentGateway::refunder(). */
interface RefundGateway
{
    /** @return array{ok: bool, reference: ?string, error: ?string} */
    public function refund(Payment $payment, int $amountMinor): array;
}
