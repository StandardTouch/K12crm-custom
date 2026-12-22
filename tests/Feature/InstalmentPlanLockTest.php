<?php

use App\Models\Installment;
use App\Services\CreditNotes;
use App\Services\Fees;
use App\Services\Finance;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->f = ledgerFixture('plan-lock');
    $this->invoice = inSchool($this->f->school, fn () => Finance::invoiceFor($this->f->app));
});
afterEach(fn () => Tenant::clear());

it('refuses to change a plan once a payment exists', function () {
    inSchool($this->f->school, function () {
        Fees::planFor($this->invoice, 2, Carbon::parse('2027-01-01'));
        Finance::recordPayment($this->invoice, 1000, 'cash', 'p-1');
    });
    $this->actingAs($this->f->admin)->withSession($this->f->session)
        ->post("/invoices/{$this->invoice->id}/plan", ['count' => 4, 'first_due' => '2027-01-01'])->assertStatus(422);

    expect(inSchool($this->f->school, fn () => Installment::count()))->toBe(2);
});

it('splits on the balance and shrinks the last instalments after a credit note', function () {
    Tenant::set($this->f->school);
    CreditNotes::issue($this->invoice, 'Goodwill', [['description' => 'x', 'amount_minor' => 10000]], null);
    Fees::planFor($this->invoice->fresh(), 3, Carbon::parse('2027-01-01'));
    expect((int) Installment::sum('amount_minor'))->toBe(94500);

    CreditNotes::issue($this->invoice->fresh(), 'Goodwill', [['description' => 'x', 'amount_minor' => 40000]], null);
    expect((int) Installment::sum('amount_minor'))->toBe(52500)->and(Installment::count())->toBe(2)
        ->and((int) Installment::where('sequence', 1)->value('amount_minor'))->toBe(31500);
});
