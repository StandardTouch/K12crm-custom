<?php

use App\Models\Family;
use App\Models\FailureEvent;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use Illuminate\Support\Facades\Http;

/** Fakes the HyperPay checkout and status calls. The status payload is what the gateway would confirm. */
function fakeHyperPay(string $checkoutId, array $status): void
{
    Http::fake([
        'eu-test.oppwa.com/v1/checkouts' => Http::response(['id' => $checkoutId, 'result' => ['code' => '000.200.100']], 200),
        'eu-test.oppwa.com/v1/checkouts/'.$checkoutId.'/payment*' => Http::response($status, 200),
    ]);
}

function paidStatus(Invoice $invoice, string $amount, string $currency = 'AED', ?string $merchant = null): array
{
    return [
        'result' => ['code' => '000.100.110'], 'amount' => $amount, 'currency' => $currency,
        'merchantTransactionId' => $merchant ?? $invoice->number,
    ];
}

it('records the amount HyperPay confirms, not the invoice total', function () {
    [$school, $parent, $invoice] = payInvoiceFor('hp-amt-1');
    setPaymentDriver($school, 'hyperpay', ['entity_id' => 'ent', 'access_token' => 'tok', 'mode' => 'test']);
    fakeHyperPay('CHK-1', paidStatus($invoice, '50.00'));

    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/pay")->assertOk();
    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/hyperpay-return?id=CHK-1")->assertRedirect('/parent');

    $payment = Payment::where('reference', 'CHK-1')->firstOrFail();
    expect($payment->amount_minor)->toBe(5000)
        ->and($invoice->fresh()->status)->toBe('Unpaid')
        ->and(PaymentAttempt::where('checkout_id', 'CHK-1')->first()->only(['status', 'paid_minor']))->toBe(['status' => 'Succeeded', 'paid_minor' => 5000]);
    expect(inSchool($school, fn () => FailureEvent::where('kind', 'payments')->where('reason', 'amount_mismatch')->exists()))->toBeTrue();
});

it('refuses a checkout id created for another invoice', function () {
    [$school, $parent, $invoiceA] = payInvoiceFor('hp-amt-2');
    setPaymentDriver($school, 'hyperpay', ['entity_id' => 'ent', 'access_token' => 'tok', 'mode' => 'test']);
    $invoiceB = inSchool($school, fn () => Invoice::create([
        'application_id' => $invoiceA->application_id, 'kind' => null, 'number' => 'INV-B-'.random_int(1, 999999), 'currency' => 'AED',
        'subtotal_minor' => 10500, 'vat_minor' => 0, 'total_minor' => 10500, 'status' => 'Unpaid',
    ]));
    fakeHyperPay('CHK-A', paidStatus($invoiceA, '105.00'));

    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoiceA->id}/pay")->assertOk();
    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoiceB->id}/hyperpay-return?id=CHK-A")->assertNotFound();

    expect(Payment::where('invoice_id', $invoiceB->id)->exists())->toBeFalse();
});

it('refuses an unknown checkout id', function () {
    [$school, $parent, $invoice] = payInvoiceFor('hp-amt-3');
    setPaymentDriver($school, 'hyperpay', ['entity_id' => 'ent', 'access_token' => 'tok', 'mode' => 'test']);

    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/hyperpay-return?id=NOPE")->assertNotFound();
});

it('refuses a result whose merchant reference or currency does not match', function () {
    [$school, $parent, $invoice] = payInvoiceFor('hp-amt-4');
    setPaymentDriver($school, 'hyperpay', ['entity_id' => 'ent', 'access_token' => 'tok', 'mode' => 'test']);
    fakeHyperPay('CHK-4', paidStatus($invoice, '105.00', 'AED', 'INV-OTHER'));

    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/pay")->assertOk();
    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/hyperpay-return?id=CHK-4")
        ->assertSessionHasErrors(['payment' => __('payments.mismatch')]);

    expect(Payment::count())->toBe(0)
        ->and(PaymentAttempt::where('checkout_id', 'CHK-4')->value('status'))->toBe('Mismatch');

    // A second hit does not call the gateway again.
    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/hyperpay-return?id=CHK-4");
    Http::assertSentCount(2);
});

it('records once when the return is hit twice', function () {
    [$school, $parent, $invoice] = payInvoiceFor('hp-amt-5');
    setPaymentDriver($school, 'hyperpay', ['entity_id' => 'ent', 'access_token' => 'tok', 'mode' => 'test']);
    fakeHyperPay('CHK-5', paidStatus($invoice, '105.00'));

    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/pay")->assertOk();
    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/hyperpay-return?id=CHK-5");
    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/hyperpay-return?id=CHK-5")->assertSessionHas('success', __('payments.paid'));

    expect(Payment::where('reference', 'CHK-5')->count())->toBe(1)
        ->and($invoice->fresh()->status)->toBe('Paid');
});

it('reads three decimals for OMR', function () {
    [$school, $parent, $invoice] = payInvoiceFor('hp-amt-6', 'OMR', 12345);
    setPaymentDriver($school, 'hyperpay', ['entity_id' => 'ent', 'access_token' => 'tok', 'mode' => 'test']);
    fakeHyperPay('CHK-6', paidStatus($invoice, '12.345', 'OMR'));

    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/pay")->assertOk();
    Http::assertSent(fn ($r) => str_contains($r->url(), '/v1/checkouts') && $r['amount'] === '12.345');
    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/hyperpay-return?id=CHK-6");

    expect(Payment::where('reference', 'CHK-6')->value('amount_minor'))->toBe(12345);
});

it('only says the receipt was emailed when one was queued', function () {
    [$school, $parent, $invoice] = payInvoiceFor('hp-amt-7');
    setPaymentDriver($school, 'hyperpay', ['entity_id' => 'ent', 'access_token' => 'tok', 'mode' => 'test']);
    fakeHyperPay('CHK-7', paidStatus($invoice, '105.00'));
    $family = Family::find($parent->family_id);
    $family->update(['primary_email' => null]);

    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/pay")->assertOk();
    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/hyperpay-return?id=CHK-7")
        ->assertSessionHas('success', __('payments.paid'));
    $payment = Payment::where('reference', 'CHK-7')->firstOrFail();
    expect(Message::where('idempotency_key', 'receipt:payment:'.$payment->id)->exists())->toBeFalse();
});
