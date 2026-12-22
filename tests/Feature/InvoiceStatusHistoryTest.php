<?php

use App\Models\BankTransaction;
use App\Models\Installment;
use App\Models\InvoiceStatusHistory;
use App\Services\Fees;
use App\Services\Finance;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->f = ledgerFixture('history');
    $this->officer = staffIn($this->f->school, 'Finance officer');
    $this->invoice = inSchool($this->f->school, fn () => Finance::invoiceFor($this->f->app));
});

afterEach(fn () => Tenant::clear());

it('records who settled an invoice and why the due date moved', function () {
    $staff = $this->actingAs($this->officer)->withSession($this->f->session);
    $staff->post("/invoices/{$this->invoice->id}/due-date", ['due_on' => '2027-03-01', 'reason' => 'Family asked']);
    $staff->post("/invoices/{$this->invoice->id}/pay", ['method' => 'cash', 'reference' => 'h-1']);

    inSchool($this->f->school, function () {
        $paid = InvoiceStatusHistory::where('subject_type', 'invoice')->where('to_value', 'Paid')->sole();
        expect($paid->from_value)->toBe('Unpaid')->and($paid->user_id)->toBe($this->officer->id)
            ->and(InvoiceStatusHistory::where('field', 'due_on')->sole()->reason)->toBe('Family asked');
    });
    $staff->getJson("/invoices/{$this->invoice->id}/history")->assertOk()->assertJsonFragment(['to' => 'Paid']);
});

it('records instalment changes, with no user when overdue', function () {
    Tenant::set($this->f->school);
    Fees::planFor($this->invoice, 2, Carbon::parse('2020-01-01'));
    Fees::markOverdue();
    expect(InvoiceStatusHistory::where('subject_type', 'installment')->where('to_value', 'Overdue')->whereNull('user_id')->count())->toBe(2);

    Finance::recordPayment($this->invoice, 52500, 'cash', 'h-2');
    expect(Installment::orderBy('sequence')->first()->status)->toBe('Paid')
        ->and(InvoiceStatusHistory::where('subject_type', 'installment')->where('to_value', 'Paid')->count())->toBe(1);
});

it('records why a bank line was ignored', function () {
    $line = inSchool($this->f->school, fn () => BankTransaction::create(['txn_date' => '2026-12-01', 'amount_minor' => 100, 'fingerprint' => 'x', 'status' => 'Unmatched']));
    $this->actingAs($this->officer)->withSession($this->f->session)->post("/finance/reconciliation/{$line->id}/ignore", ['reason' => 'Not a fee']);

    expect(inSchool($this->f->school, fn () => InvoiceStatusHistory::where('subject_type', 'bank_transaction')->sole()->reason))->toBe('Not a fee');
});

it('protects the history endpoint', function () {
    $reviewer = staffIn($this->f->school, 'Academic reviewer');
    $this->actingAs($reviewer)->withSession($this->f->session)->get("/invoices/{$this->invoice->id}/history")->assertForbidden();

    $other = ledgerFixture('history-other');
    $this->actingAs($other->admin)->withSession($other->session)->get("/invoices/{$this->invoice->id}/history")->assertNotFound();
});
