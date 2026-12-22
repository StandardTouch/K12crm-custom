<?php

use App\Models\Payment;
use App\Services\Finance;
use App\Support\Tenant;

afterEach(fn () => Tenant::clear());

it('takes the same reference with a different amount, and reports an exact repeat', function () {
    $f = ledgerFixture('manual-ref');
    $invoice = inSchool($f->school, fn () => Finance::invoiceFor($f->app));
    $post = fn (string $amount) => $this->actingAs($f->admin)->withSession($f->session)
        ->post("/invoices/{$invoice->id}/pay", ['method' => 'cash', 'reference' => 'RCPT-1', 'amount' => $amount]);

    $post('100.00')->assertSessionHas('success');
    $post('200.00')->assertSessionHas('success');
    $post('100.00')->assertSessionHas('error');

    expect(inSchool($f->school, fn () => Payment::count()))->toBe(2);
});

it('allows the same typed reference on two invoices and two schools', function () {
    foreach (['ref-a', 'ref-b'] as $slug) {
        $f = ledgerFixture($slug);
        inSchool($f->school, function () use ($f) {
            $invoice = Finance::invoiceFor($f->app);
            Finance::recordPayment($invoice, 1000, 'cash', 'SAME');
        });
    }

    expect(Payment::where('reference', 'SAME')->count())->toBe(2);
});
