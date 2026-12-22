<?php

use App\Models\DepositRule;
use App\Services\Deposits;
use App\Services\Finance;
use App\Support\Tenant;
use Illuminate\Validation\ValidationException;

/** Returns the payment of a paid deposit invoice. */
function paidDeposit(object $f, bool $refundable = true)
{
    Tenant::set($f->school);
    DepositRule::create(['grade_id' => null, 'amount_minor' => 20000, 'refundable' => $refundable]);
    $invoice = Deposits::invoiceOnAcceptance($f->app)->invoice;
    Finance::invoiceFor($f->app);

    return Finance::recordPayment($invoice, $invoice->total_minor, 'card', 'g-1');
}

afterEach(fn () => Tenant::clear());

it('refuses to refund a deposit already credited to the fee invoice', function () {
    $payment = paidDeposit(ledgerFixture('guard-credited'));
    $number = \App\Models\Invoice::where('kind', 'fee')->value('number');

    expect(fn () => Finance::refund($payment))->toThrow(ValidationException::class, $number);
});

it('still refuses a non-refundable deposit', function () {
    $payment = paidDeposit(ledgerFixture('guard-nonref', 0), false);

    expect(fn () => Finance::refund($payment))->toThrow(ValidationException::class, 'non-refundable');
});

it('allows refunding an uncredited refundable deposit, which is then not credited', function () {
    $f = ledgerFixture('guard-open', 0);
    $payment = paidDeposit($f);
    Finance::refund($payment);
    \App\Models\FeeItem::create(['name' => 'Tuition', 'amount_minor' => 100000]);

    expect($payment->fresh()->status)->toBe('Refunded')->and(Finance::invoiceFor($f->app)->total_minor)->toBe(105000);
});
