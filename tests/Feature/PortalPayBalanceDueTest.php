<?php

use App\Models\CreditNote;
use App\Models\Installment;
use App\Models\Payment;
use App\Services\Finance;
use Illuminate\Support\Facades\Http;

it('Finance::balanceDue subtracts part payments', function () {
    [$school, , $invoice] = payInvoiceFor('bal-1');
    inSchool($school, function () use ($invoice) {
        Finance::recordPayment($invoice, 3000, 'bank_transfer', 'BT-1');
        expect(Finance::balanceDue($invoice->fresh()))->toBe(7500);
    });
});

it('Finance::balanceDue subtracts credit notes', function () {
    [$school, , $invoice] = payInvoiceFor('bal-2');
    inSchool($school, function () use ($invoice) {
        CreditNote::create(['invoice_id' => $invoice->id, 'number' => 'CN-T-1', 'reason' => 'Test', 'subtotal_minor' => 1000, 'vat_minor' => 50, 'total_minor' => 1050, 'issued_at' => now()]);
        expect(Finance::balanceDue($invoice->fresh()))->toBe(9450);
    });
});

it('returns only the next instalment when a plan exists', function () {
    [$school, , $invoice] = payInvoiceFor('bal-3');
    inSchool($school, function () use ($invoice) {
        foreach ([1, 2, 3] as $seq) {
            Installment::create(['invoice_id' => $invoice->id, 'sequence' => $seq, 'due_on' => now()->addMonths($seq)->toDateString(), 'amount_minor' => 3500, 'status' => 'Due']);
        }
        $invoice = $invoice->fresh();
        expect(Finance::balanceDue($invoice))->toBe(3500);
        Finance::recordPayment($invoice, 1000, 'bank_transfer', 'BT-A');
        expect(Finance::balanceDue($invoice->fresh()))->toBe(2500);
        Finance::recordPayment($invoice->fresh(), 2500, 'bank_transfer', 'BT-B');
        expect(Finance::balanceDue($invoice->fresh()))->toBe(3500);
    });
});

it('fake checkout charges the balance due', function () {
    [$school, $parent, $invoice] = payInvoiceFor('bal-4');
    inSchool($school, fn () => Finance::recordPayment($invoice, 3000, 'bank_transfer', 'BT-9'));

    $res = $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/pay")->assertOk();
    expect($res->viewData('page')['props']['invoice']['total'])->toBe('AED 75.00');
    $attempt = $res->viewData('page')['props']['attempt'];

    $this->actingAs($parent, 'parent')->post("/parent/invoices/{$invoice->id}/pay", ['result' => 'success', 'attempt' => $attempt])->assertRedirect('/parent');

    expect(Payment::where('reference', $attempt)->value('amount_minor'))->toBe(7500)
        ->and($invoice->fresh()->status)->toBe('Paid');
});

it('HyperPay checkout is created for the balance due', function () {
    [$school, $parent, $invoice] = payInvoiceFor('bal-5');
    inSchool($school, fn () => Finance::recordPayment($invoice, 3000, 'bank_transfer', 'BT-8'));
    setPaymentDriver($school, 'hyperpay', ['entity_id' => 'ent', 'access_token' => 'tok', 'mode' => 'test']);
    Http::fake(['eu-test.oppwa.com/v1/checkouts' => Http::response(['id' => 'CHK-BAL', 'result' => ['code' => '000.200.100']], 200)]);

    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/pay")->assertOk();

    Http::assertSent(fn ($r) => $r['amount'] === '75.00');
});

it('fees page shows balance and due now', function () {
    [$school, $parent, $invoice] = payInvoiceFor('bal-6');
    inSchool($school, fn () => Finance::recordPayment($invoice, 3000, 'bank_transfer', 'BT-7'));

    $this->actingAs($parent, 'parent')->get('/parent/fees')
        ->assertInertia(fn ($page) => $page->where('invoices.0.dueNow', 'AED 75.00')->where('invoices.0.balance', 'AED 75.00'));
});
