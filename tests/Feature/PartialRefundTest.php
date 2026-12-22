<?php

use App\Models\InvoiceStatusHistory;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\Finance;
use App\Support\Tenant;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->f = ledgerFixture('refunds');
    [$this->invoice, $this->payment] = inSchool($this->f->school, function () {
        $invoice = Finance::invoiceFor($this->f->app); // 1,050.00

        return [$invoice, Finance::recordPayment($invoice, 105000, 'card', 'r-1')];
    });
});

function postRefund(object $t, array $data = []): \Illuminate\Testing\TestResponse
{
    return $t->actingAs($t->f->admin)->withSession($t->f->session)->post("/payments/{$t->payment->id}/refund",
        $data + ['amount' => '200.00', 'reason' => 'Overcharged', 'request_id' => 'req-1']);
}

function fresh(object $t, $model)
{
    return inSchool($t->f->school, fn () => $model->fresh());
}

it('refunds part of a payment with a reason and writes history', function () {
    postRefund($this)->assertSessionHasNoErrors();

    expect(fresh($this, $this->payment)->status)->toBe('PartiallyRefunded')
        ->and(fresh($this, $this->payment)->refunded_minor)->toBe(20000)
        ->and(fresh($this, $this->invoice)->status)->toBe('PartiallyRefunded');
    inSchool($this->f->school, function () {
        expect(Refund::sole()->channel)->toBe('manual')
            ->and(\App\Services\CreditNotes::balance($this->invoice->fresh()))->toBe(20000)
            ->and(InvoiceStatusHistory::where('reason', 'Overcharged')->where('user_id', $this->f->admin->id)->pluck('subject_type')->sort()->values()->all())
            ->toBe(['invoice', 'payment']);
    });
});

it('marks the payment and invoice Refunded when the rest is refunded', function () {
    postRefund($this);
    postRefund($this, ['amount' => null, 'request_id' => 'req-2'])->assertSessionHasNoErrors();

    expect(fresh($this, $this->payment)->status)->toBe('Refunded')->and(fresh($this, $this->invoice)->status)->toBe('Refunded');
    postRefund($this, ['request_id' => 'req-3'])->assertSessionHasErrors('refund');
});

it('refuses more than the remaining amount, and a missing reason', function () {
    postRefund($this, ['amount' => '2000.00'])->assertSessionHasErrors('amount');
    postRefund($this, ['reason' => ''])->assertSessionHasErrors('reason');
    expect(inSchool($this->f->school, fn () => Refund::count()))->toBe(0);
});

it('is idempotent for the same request id', function () {
    postRefund($this);
    postRefund($this);
    expect(inSchool($this->f->school, fn () => Refund::count()))->toBe(1);
});

it('does not mark the invoice Refunded while money is kept', function () {
    inSchool($this->f->school, function () {
        Finance::refund($this->payment, 100000, 'x');
        $second = Finance::recordPayment($this->invoice->fresh(), 100000, 'cash', 'r-2');
        Finance::refund($second, null, 'x');

        expect($this->invoice->fresh()->status)->toBe('PartiallyRefunded');
    });
});

it('sends a card refund through the fake gateway', function () {
    inSchool($this->f->school, fn () => $this->payment->update(['gateway_payment_id' => 'gw-1']));
    setPaymentDriver($this->f->school, 'fake');
    postRefund($this)->assertSessionHasNoErrors();

    $refund = inSchool($this->f->school, fn () => Refund::sole());
    expect($refund->channel)->toBe('gateway')->and($refund->gateway_reference)->toStartWith('FAKE-RF-');
});

it('refuses a card refund when no payments driver is set up', function () {
    $this->f->school->update(['is_demo' => false]);
    inSchool($this->f->school, fn () => $this->payment->update(['gateway_payment_id' => 'gw-1']));
    postRefund($this)->assertSessionHasErrors(['refund' => __('finance.refund_config_pending')]);

    expect(inSchool($this->f->school, fn () => Refund::count()))->toBe(0)
        ->and(fresh($this, $this->payment)->status)->toBe('Succeeded');
});

it('calls HyperPay with paymentType RF', function () {
    Http::fake(['*' => Http::response(['id' => 'rf-9', 'result' => ['code' => '000.100.110']])]);
    inSchool($this->f->school, fn () => $this->payment->update(['gateway_payment_id' => 'gw-7']));
    setPaymentDriver($this->f->school, 'hyperpay', ['entity_id' => 'e', 'access_token' => 't']);
    postRefund($this)->assertSessionHasNoErrors();

    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/payments/gw-7') && $r['paymentType'] === 'RF' && $r['amount'] === '200.00');
});

it('returns 403 without payments.refund and 404 across schools', function () {
    $officer = staffIn($this->f->school, 'Admissions officer');
    $this->actingAs($officer)->withSession($this->f->session)
        ->post("/payments/{$this->payment->id}/refund", ['reason' => 'abc', 'request_id' => 'z'])->assertForbidden();

    $other = ledgerFixture('refunds-other');
    $this->actingAs($other->admin)->withSession($other->session)
        ->post("/payments/{$this->payment->id}/refund", ['reason' => 'abc', 'request_id' => 'z'])->assertNotFound();
});
