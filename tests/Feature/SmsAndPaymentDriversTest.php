<?php

use App\Models\IntegrationSetting;
use App\Services\Channels\Channels;
use App\Services\Channels\UnifonicSms;
use App\Services\Payments\HyperPay;
use App\Support\Tenant;
use Illuminate\Support\Facades\Http;

it('sends SMS through Unifonic when the school has saved the sms driver', function () {
    $school = makeSchool('sms-a');
    $admin = staffIn($school, 'School administrator');
    Tenant::set($school);
    Http::fake(['el.cloud.unifonic.com/*' => Http::response(['errorCode' => 'MSG-0000', 'data' => ['MessageID' => 'M1']], 200)]);

    $this->actingAs($admin, 'web')->post('/settings/channel', ['service' => 'sms', 'driver' => 'unifonic', 'api_key' => 'test-appsid', 'sender_id' => 'Almaha'])->assertRedirect();

    $res = Channels::for('sms')->send('+966500000001', 'Hello');

    expect($res)->toMatchArray(['ok' => true, 'provider_message_id' => 'M1']);
    Http::assertSent(fn ($req) => $req['AppSid'] === 'test-appsid' && $req['SenderID'] === 'Almaha' && $req['Recipient'] === '966500000001');
});

it('keeps SMS on the fake driver until a real one is saved', function () {
    $school = makeSchool('sms-b');
    Tenant::set($school);
    expect(Channels::for('sms')->name())->not->toBe('unifonic');
});

it('refuses to send through Unifonic with no credentials and reports the error', function () {
    $res = (new UnifonicSms('', ''))->send('+966500000002', 'x');
    expect($res)->toMatchArray(['ok' => false, 'error' => 'unifonic_not_configured']);
});

it('creates a HyperPay checkout with the amount in major units and reads a paid status', function () {
    Http::fake([
        'eu-test.oppwa.com/v1/checkouts' => Http::response(['id' => 'CHK1', 'result' => ['code' => '000.200.100', 'description' => 'ok']], 200),
        'eu-test.oppwa.com/v1/checkouts/CHK1/payment*' => Http::response(['result' => ['code' => '000.100.110', 'description' => 'paid']], 200),
    ]);
    $hp = new HyperPay('8a829', 'token');

    $created = $hp->createCheckout(10500, 'AED', 'INV-1');
    expect($created)->toMatchArray(['ok' => true, 'checkout_id' => 'CHK1']);
    Http::assertSent(fn ($req) => str_contains($req->url(), '/v1/checkouts') && $req['amount'] === '105.00' && $req['paymentType'] === 'DB');

    expect($hp->paymentStatus('CHK1'))->toMatchArray(['ok' => true, 'paid' => true]);
});

it('uses three decimals for OMR and refuses a HyperPay call with no keys', function () {
    Http::fake(['eu-test.oppwa.com/*' => Http::response(['id' => 'C2', 'result' => ['code' => '000.200.100']], 200)]);
    (new HyperPay('e', 't'))->createCheckout(12345, 'OMR', 'INV-2', 3);
    Http::assertSent(fn ($req) => $req['amount'] === '12.345');

    expect((new HyperPay('', ''))->createCheckout(100, 'AED', 'X'))->toMatchArray(['ok' => false, 'error' => 'hyperpay_not_configured']);
});
