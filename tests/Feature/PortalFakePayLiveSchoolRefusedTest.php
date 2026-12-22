<?php

use App\Models\Payment;
use App\Models\PaymentAttempt;

it('returns 404 for the fake pay endpoint in a non-demo school even with the fake driver saved', function () {
    [$school, $parent, $invoice] = payInvoiceFor('live-a', 'AED', 10500, false);
    setPaymentDriver($school, 'fake');
    inSchool($school, fn () => PaymentAttempt::create(['invoice_id' => $invoice->id, 'driver' => 'fake', 'checkout_id' => 'FAKE-1', 'amount_minor' => 10500, 'currency' => 'AED']));

    $this->actingAs($parent, 'parent')->post("/parent/invoices/{$invoice->id}/pay", ['result' => 'success', 'attempt' => 'FAKE-1'])->assertNotFound();

    expect(Payment::count())->toBe(0)->and($invoice->fresh()->status)->toBe('Unpaid');
});

it('returns 404 for fake pay when the driver is hyperpay', function () {
    [$school, $parent, $invoice] = payInvoiceFor('live-b');
    setPaymentDriver($school, 'hyperpay', ['entity_id' => 'ent', 'access_token' => 'tok', 'mode' => 'test']);
    inSchool($school, fn () => PaymentAttempt::create(['invoice_id' => $invoice->id, 'driver' => 'fake', 'checkout_id' => 'FAKE-2', 'amount_minor' => 10500, 'currency' => 'AED']));

    $this->actingAs($parent, 'parent')->post("/parent/invoices/{$invoice->id}/pay", ['result' => 'success', 'attempt' => 'FAKE-2'])->assertNotFound();

    expect(Payment::count())->toBe(0);
});

it('shows configuration pending and no pay button when the school has no gateway', function () {
    [$school, $parent, $invoice] = payInvoiceFor('live-c', 'AED', 10500, false);

    $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/pay")
        ->assertRedirect('/parent')
        ->assertSessionHasErrors(['payment' => __('payments.configuration_pending')]);

    $this->actingAs($parent, 'parent')->get('/parent/fees')
        ->assertInertia(fn ($page) => $page->where('paymentsPending', true)->where('invoices.0.payable', false));

    $this->actingAs($parent, 'parent')->get('/parent')
        ->assertInertia(fn ($page) => $page->where('paymentsPending', true));
});

it('posts the fake checkout to the parent pay route', function () {
    [$school, $parent, $invoice] = payInvoiceFor('live-d');

    $res = $this->actingAs($parent, 'parent')->get("/parent/invoices/{$invoice->id}/pay")->assertOk();
    $props = $res->viewData('page')['props'];

    expect($res->viewData('page')['component'])->toBe('Parent/FakeCheckout')
        ->and($props['payUrl'])->toBe("/parent/invoices/{$invoice->id}/pay")
        ->and(str_starts_with($props['attempt'], 'FAKE-'))->toBeTrue();
    expect(PaymentAttempt::where('checkout_id', $props['attempt'])->where('amount_minor', 10500)->exists())->toBeTrue();
    expect(file_get_contents(resource_path('js/Pages/Parent/FakeCheckout.vue')))->not->toContain('`/invoices/');
});

it('rejects a forged attempt key', function () {
    [$school, $parent, $invoice] = payInvoiceFor('live-e');

    $this->actingAs($parent, 'parent')->post("/parent/invoices/{$invoice->id}/pay", ['result' => 'success', 'attempt' => 'FAKE-FORGED'])->assertNotFound();

    expect(Payment::count())->toBe(0);
});

it('refuses another school invoice', function () {
    [$schoolA, $parentA] = payInvoiceFor('live-f');
    [$schoolB, , $invoiceB] = payInvoiceFor('live-g');

    $this->actingAs($parentA, 'parent')->get("/parent/invoices/{$invoiceB->id}/pay")->assertNotFound();
    $this->actingAs($parentA, 'parent')->post("/parent/invoices/{$invoiceB->id}/pay", ['result' => 'success', 'attempt' => 'FAKE-X'])->assertNotFound();

    expect(Payment::count())->toBe(0);
});
