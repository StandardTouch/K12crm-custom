<?php

use App\Models\Message;
use App\Services\Finance;
use App\Services\PaymentReminders;
use App\Support\Tenant;
use Carbon\Carbon;

afterEach(fn () => Tenant::clear());

it('sends again after the due date moves, but not on a repeat run', function () {
    $f = ledgerFixture('remind-moved');
    Tenant::set($f->school);
    $invoice = Finance::invoiceFor($f->app);
    $day = fn (string $d) => Carbon::parse($d, $f->school->timezone);

    Finance::setDueDate($invoice, '2027-01-10');
    expect(PaymentReminders::run($day('2027-01-10')))->toBe(1)->and(PaymentReminders::run($day('2027-01-10')))->toBe(0);
    Finance::setDueDate($invoice, '2027-02-10');
    expect(PaymentReminders::run($day('2027-02-10')))->toBe(1)->and(Message::count())->toBe(2);
});
