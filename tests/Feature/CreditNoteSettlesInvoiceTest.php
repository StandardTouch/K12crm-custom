<?php

use App\Models\Payment;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\Services\CreditNotes;
use App\Services\Finance;
use App\Support\Tenant;

beforeEach(function () {
    $this->f = ledgerFixture('cn-settle');
    Tenant::set($this->f->school);
    $this->invoice = Finance::invoiceFor($this->f->app); // 1,050.00
});

afterEach(fn () => Tenant::clear());

function creditOff(object $invoice, int $net): void
{
    CreditNotes::issue($invoice->fresh(), 'Goodwill', [['description' => 'Goodwill', 'amount_minor' => $net]], null);
}

it('marks the invoice Paid when payments plus credit notes clear the balance', function () {
    Finance::recordPayment($this->invoice, 40000, 'cash', 'a');
    creditOff($this->invoice, 20000); // 21,000 with VAT
    Finance::recordPayment($this->invoice, 44000, 'cash', 'b');

    expect($this->invoice->fresh()->status)->toBe('Paid');
});

it('marks the invoice Paid when a credit note clears the remaining balance', function () {
    Finance::recordPayment($this->invoice, 84000, 'cash', 'a');
    creditOff($this->invoice, 20000);

    expect($this->invoice->fresh()->status)->toBe('Paid');
});

it('fires payment.received once', function () {
    Workflow::create(['name' => 'Paid', 'trigger' => 'payment.received', 'actions' => [], 'is_active' => true]);
    creditOff($this->invoice, 20000);
    Finance::recordPayment($this->invoice, 84000, 'cash', 'b');
    Finance::recordPayment($this->invoice, 84000, 'cash', 'b');

    expect(WorkflowRun::count())->toBe(1)->and(Payment::count())->toBe(1);
});

it('shows a settled invoice as not payable and refuses the checkout', function () {
    creditOff($this->invoice, 100000);
    Tenant::clear();
    $parent = $this->actingAs($this->f->guardian, 'parent')->withSession($this->f->session);

    $parent->get('/parent/fees')->assertInertia(fn ($p) => $p->where('invoices.0.payable', false));
    $parent->get("/parent/invoices/{$this->invoice->id}/pay")->assertRedirect('/parent')
        ->assertSessionHas('success', __('payments.already_paid'));
    $parent->post("/parent/invoices/{$this->invoice->id}/pay", ['result' => 'success', 'attempt' => 'nope']);
    expect(inSchool($this->f->school, fn () => Payment::count()))->toBe(0);
});
