<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\IntegrationSetting;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Tenant;
use Illuminate\Support\Facades\Http;

function hyperPayInvoice(string $slug): array
{
    $school = makeSchool($slug);
    [$family, $parent, $student] = familyIn($school, 'Pay'.random_int(1, 99999));
    Tenant::set($school);
    $app = Application::create([
        'ref_no' => 'APP-HP-'.random_int(1, 999999), 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => 2027, 'stage' => 'Payment Pending',
    ]);
    $invoice = Invoice::create(['application_id' => $app->id, 'number' => 'INV-HP-'.random_int(1, 999999), 'currency' => 'AED', 'subtotal_minor' => 10000, 'vat_minor' => 500, 'total_minor' => 10500, 'status' => 'Unpaid']);

    return [$school, $parent, $invoice];
}

it('shows the HyperPay widget when the payments driver is saved, and falls back to the fake page otherwise', function () {
    [$school, $parent, $invoice] = hyperPayInvoice('hp-a');
    Http::fake(['eu-test.oppwa.com/v1/checkouts' => Http::response(['id' => 'CHK-A', 'result' => ['code' => '000.200.100']], 200)]);

    IntegrationSetting::create(['service' => 'payments', 'driver' => 'hyperpay', 'config' => ['entity_id' => 'ent', 'access_token' => 'tok', 'mode' => 'test']]);
    $this->actingAs($parent, 'parent')->get('/parent/invoices/'.$invoice->id.'/pay')
        ->assertOk()->assertInertia(fn ($page) => $page->component('Parent/HyperPayCheckout', false)->where('checkoutId', 'CHK-A'));

    IntegrationSetting::where('service', 'payments')->update(['driver' => 'fake']);
    $this->actingAs($parent, 'parent')->get('/parent/invoices/'.$invoice->id.'/pay')
        ->assertOk()->assertInertia(fn ($page) => $page->component('Parent/FakeCheckout', false));
});

it('records a HyperPay payment once, only after the server confirms it is paid', function () {
    [$school, $parent, $invoice] = hyperPayInvoice('hp-b');
    IntegrationSetting::create(['service' => 'payments', 'driver' => 'hyperpay', 'config' => ['entity_id' => 'ent', 'access_token' => 'tok', 'mode' => 'test']]);
    Http::fake([
        'eu-test.oppwa.com/v1/checkouts' => Http::response(['id' => 'CHK-B', 'result' => ['code' => '000.200.100']], 200),
        'eu-test.oppwa.com/v1/checkouts/CHK-B/payment*' => Http::response([
            'result' => ['code' => '000.100.110'], 'amount' => '105.00', 'currency' => 'AED', 'merchantTransactionId' => $invoice->number,
        ], 200),
    ]);

    $this->actingAs($parent, 'parent')->get('/parent/invoices/'.$invoice->id.'/pay')->assertOk();
    $this->actingAs($parent, 'parent')->get('/parent/invoices/'.$invoice->id.'/hyperpay-return?id=CHK-B')->assertRedirect('/parent');
    $this->actingAs($parent, 'parent')->get('/parent/invoices/'.$invoice->id.'/hyperpay-return?id=CHK-B')->assertRedirect('/parent');

    expect(Payment::where('reference', 'CHK-B')->count())->toBe(1)
        ->and($invoice->fresh()->status)->toBe('Paid');
});

it('does not record a HyperPay payment that is not paid', function () {
    [$school, $parent, $invoice] = hyperPayInvoice('hp-c');
    IntegrationSetting::create(['service' => 'payments', 'driver' => 'hyperpay', 'config' => ['entity_id' => 'ent', 'access_token' => 'tok', 'mode' => 'test']]);
    Http::fake([
        'eu-test.oppwa.com/v1/checkouts' => Http::response(['id' => 'CHK-C', 'result' => ['code' => '000.200.100']], 200),
        'eu-test.oppwa.com/v1/checkouts/CHK-C/payment*' => Http::response(['result' => ['code' => '800.900.300', 'description' => 'declined']], 200),
    ]);

    $this->actingAs($parent, 'parent')->get('/parent/invoices/'.$invoice->id.'/pay')->assertOk();
    $this->actingAs($parent, 'parent')->get('/parent/invoices/'.$invoice->id.'/hyperpay-return?id=CHK-C')->assertRedirect('/parent');

    expect(Payment::where('reference', 'CHK-C')->exists())->toBeFalse()
        ->and(\App\Models\PaymentAttempt::where('checkout_id', 'CHK-C')->value('status'))->toBe('Pending');
});
