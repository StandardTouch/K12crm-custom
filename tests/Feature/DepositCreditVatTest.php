<?php

use App\Models\DepositRule;
use App\Services\Deposits;
use App\Services\Finance;
use App\Services\Receipts;
use App\Support\Tenant;

/** Pays a deposit and returns [deposit invoice, credited fee invoice]. */
function creditedPair(object $f, int $deposit): array
{
    Tenant::set($f->school);
    DepositRule::create(['grade_id' => null, 'amount_minor' => $deposit, 'refundable' => true]);
    $dep = Deposits::invoiceOnAcceptance($f->app)->invoice;
    Finance::recordPayment($dep, $dep->total_minor, 'card', 'vat-d');

    return [$dep, Finance::invoiceFor($f->app)];
}

afterEach(fn () => Tenant::clear());

it('keeps subtotal plus VAT equal to total and reduces VAT by the deposit share', function () {
    [, $fee] = creditedPair(ledgerFixture('vat-share'), 20000);

    expect($fee->subtotal_minor + $fee->vat_minor)->toBe($fee->total_minor)
        ->and($fee->subtotal_minor)->toBe(80000)
        ->and($fee->vat_minor)->toBe(4000);
});

it('credits only up to the fee balance, in proportion', function () {
    [$dep, $fee] = creditedPair(ledgerFixture('vat-partial', 10000), 20000);

    expect($fee->total_minor)->toBe(0)->and($fee->vat_minor)->toBe(0)->and($fee->subtotal_minor)->toBe(0)
        ->and($fee->status)->toBe('Paid')
        ->and(\App\Models\Deposit::sole()->applied_minor)->toBe(10500)
        ->and($dep->total_minor)->toBe(21000);
});

it('shows the invoice VAT on the receipt for a full payment', function () {
    [, $fee] = creditedPair(ledgerFixture('vat-receipt'), 20000);
    $payment = Finance::recordPayment($fee, $fee->total_minor, 'card', 'full');

    expect(Receipts::vatIncluded($payment))->toBe($fee->vat_minor);
});

it('works with a 3-decimal currency', function () {
    $f = ledgerFixture('vat-omr', 1850525);
    $f->school->update(['currency' => 'OMR', 'country' => 'OM']);
    [, $fee] = creditedPair($f, 250125);

    expect($fee->subtotal_minor + $fee->vat_minor)->toBe($fee->total_minor)->and($fee->vat_minor)->toBeGreaterThanOrEqual(0);
});
