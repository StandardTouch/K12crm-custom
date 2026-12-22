<?php

use App\Services\CreditNotes;
use App\Services\Finance;
use App\Services\Statements;
use App\Support\Tenant;

afterEach(fn () => Tenant::clear());

it('shows the payment and the refund once each, and closes at the balance', function (?int $amount) {
    $f = ledgerFixture('statement');
    Tenant::set($f->school);
    $invoice = Finance::invoiceFor($f->app);
    $payment = Finance::recordPayment($invoice, 105000, 'card', 's-1');
    Finance::refund($payment, $amount, 'Change of mind');

    $statement = Statements::forFamily($f->family);
    expect(collect($statement['rows'])->pluck('type')->sort()->values()->all())->toBe(['invoice', 'payment', 'refund'])
        ->and($statement['closing'])->toBe(CreditNotes::balance($invoice->fresh()));
})->with(['full refund' => [null], 'partial refund' => [30000]]);
