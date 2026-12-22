<?php

use App\Models\Deposit;
use App\Models\DepositRule;
use App\Models\FeeItem;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Offer;
use App\Services\Deposits;
use App\Services\Finance;
use App\Support\Tenant;

function acceptWithDeposit(object $f, int $deposit = 20000): void
{
    $offer = inSchool($f->school, function () use ($f, $deposit) {
        DepositRule::create(['grade_id' => null, 'amount_minor' => $deposit, 'refundable' => true]);

        return Offer::create(['application_id' => $f->app->id, 'status' => 'Sent', 'body_en' => 'x', 'body_ar' => 'y']);
    });
    test()->actingAs($f->guardian, 'parent')->withSession($f->session)
        ->post('/parent/offers/'.$offer->id.'/respond', ['decision' => 'accept'])->assertRedirect();
    Tenant::set($f->school);
}

afterEach(fn () => Tenant::clear());

it('invoices the deposit before the fee invoice on acceptance', function () {
    $f = ledgerFixture('dep-order');
    acceptWithDeposit($f);

    $deposit = Invoice::where('kind', 'deposit')->sole();
    $fee = Invoice::where('kind', 'fee')->sole();
    expect($deposit->id)->toBeLessThan($fee->id);
});

it('credits the paid deposit to the open fee invoice', function () {
    $f = ledgerFixture('dep-credit');
    acceptWithDeposit($f);
    $deposit = Invoice::where('kind', 'deposit')->sole();
    $before = Invoice::where('kind', 'fee')->sole()->total_minor;

    Finance::recordPayment($deposit, $deposit->total_minor, 'card', 'd-1');

    $fee = Invoice::where('kind', 'fee')->sole();
    expect($fee->total_minor)->toBe($before - $deposit->total_minor)
        ->and(InvoiceLine::where('invoice_id', $fee->id)->where('description', 'Deposit credit')->count())->toBe(1)
        ->and(Deposit::sole()->status)->toBe('Applied');
});

it('credits a deposit paid before a staff-created fee invoice', function () {
    $f = ledgerFixture('dep-later', 0);
    acceptWithDeposit($f);
    $deposit = Invoice::where('kind', 'deposit')->sole();
    Finance::recordPayment($deposit, $deposit->total_minor, 'card', 'd-2');
    expect(Invoice::where('kind', 'fee')->count())->toBe(0);

    FeeItem::create(['name' => 'Tuition', 'amount_minor' => 100000]);
    $fee = Finance::invoiceFor($f->app);

    expect($fee->total_minor)->toBe(105000 - 21000)->and(Deposit::sole()->status)->toBe('Applied');
});

it('does not invoice the deposit twice when acceptance is repeated', function () {
    $f = ledgerFixture('dep-twice');
    acceptWithDeposit($f);
    Deposits::invoiceOnAcceptance($f->app);

    expect(Deposit::count())->toBe(1)->and(Invoice::where('kind', 'deposit')->count())->toBe(1);
});
