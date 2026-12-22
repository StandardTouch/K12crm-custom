<?php

use App\Models\CreditNote;
use App\Models\Message;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Services\Finance;

it('records one payment when the same fake attempt is posted twice', function () {
    [, $parent, $invoice] = payInvoiceFor('twice-1');
    $attempt = $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/pay")->viewData('page')['props']['attempt'];

    $this->actingAs($parent, 'parent')->post("/parent/invoices/{$invoice->id}/pay", ['result' => 'success', 'attempt' => $attempt]);
    $this->actingAs($parent, 'parent')->post("/parent/invoices/{$invoice->id}/pay", ['result' => 'success', 'attempt' => $attempt]);

    $payment = Payment::where('reference', $attempt)->firstOrFail();
    expect(Payment::where('reference', $attempt)->count())->toBe(1)
        ->and(Message::where('idempotency_key', 'receipt:payment:'.$payment->id)->count())->toBe(1);
});

it('refuses to pay an invoice that is already paid', function () {
    [$school, $parent, $invoice] = payInvoiceFor('twice-2');
    inSchool($school, fn () => Finance::recordPayment($invoice, 10500, 'bank_transfer', 'BT-FULL'));

    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/pay")
        ->assertSessionHas('success', __('payments.already_paid'));

    inSchool($school, fn () => PaymentAttempt::create(['invoice_id' => $invoice->id, 'driver' => 'fake', 'checkout_id' => 'FAKE-PAID', 'amount_minor' => 10500, 'currency' => 'AED']));
    $before = Payment::count();
    $this->actingAs($parent, 'parent')->post("/parent/invoices/{$invoice->id}/pay", ['result' => 'success', 'attempt' => 'FAKE-PAID'])
        ->assertSessionHasErrors(['payment' => __('payments.already_paid')]);

    expect(Payment::count())->toBe($before);
});

it('refuses an invoice fully covered by credit notes', function () {
    [$school, $parent, $invoice] = payInvoiceFor('twice-3');
    inSchool($school, fn () => CreditNote::create(['invoice_id' => $invoice->id, 'number' => 'CN-FULL', 'reason' => 'Test', 'subtotal_minor' => 10000, 'vat_minor' => 500, 'total_minor' => 10500, 'issued_at' => now()]));

    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/pay")->assertRedirect();

    expect(PaymentAttempt::where('invoice_id', $invoice->id)->exists())->toBeFalse();
});

it('second attempt after the first succeeded does not overcharge', function () {
    [, $parent, $invoice] = payInvoiceFor('twice-4');
    $a = $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/pay")->viewData('page')['props']['attempt'];
    $b = $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/pay")->viewData('page')['props']['attempt'];

    $this->actingAs($parent, 'parent')->post("/parent/invoices/{$invoice->id}/pay", ['result' => 'success', 'attempt' => $a]);
    $this->actingAs($parent, 'parent')->post("/parent/invoices/{$invoice->id}/pay", ['result' => 'success', 'attempt' => $b])
        ->assertSessionHasErrors(['payment' => __('payments.already_paid')]);

    expect((int) Payment::where('invoice_id', $invoice->id)->where('status', 'Succeeded')->sum('amount_minor'))->toBe(10500);
});
