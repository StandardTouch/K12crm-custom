<?php

use App\Models\IntegrationSetting;
use App\Services\Channels\Channels;
use App\Services\Channels\TwilioWhatsApp;
use App\Services\Channels\UnifonicWhatsApp;
use App\Support\Tenant;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->school = makeSchool('wa-drivers');
    Tenant::set($this->school);
});

afterEach(fn () => Tenant::clear());

it('uses Twilio for WhatsApp when it is chosen, and sends to the WhatsApp address', function () {
    IntegrationSetting::updateOrCreate(['service' => 'whatsapp'], ['driver' => 'twilio', 'config' => [
        'account_sid' => 'AC123', 'auth_token' => 'tok', 'from' => '+971500000000',
    ]]);
    expect(Channels::for('whatsapp'))->toBeInstanceOf(TwilioWhatsApp::class);

    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM999'], 201)]);
    $result = Channels::for('whatsapp')->send('+971 50 111 2233', 'Your tour is booked.');

    expect($result)->toMatchArray(['ok' => true, 'provider_message_id' => 'SM999']);
    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/Accounts/AC123/Messages.json')
            && $request['To'] === 'whatsapp:+971501112233'
            && $request['From'] === 'whatsapp:+971500000000'
            && $request['Body'] === 'Your tour is booked.';
    });
});

it('reports Twilio error codes without throwing', function () {
    Http::fake(['api.twilio.com/*' => Http::response(['code' => 21211, 'message' => 'Invalid To'], 400)]);
    $driver = new TwilioWhatsApp('AC1', 'tok', '+971500000000');

    expect($driver->send('+971500000001', 'hi'))->toMatchArray(['ok' => false, 'error' => 'twilio_21211']);
});

it('says so when Twilio is not configured, and never calls out', function () {
    Http::fake();
    expect((new TwilioWhatsApp('', '', ''))->send('+971500000001', 'hi'))->toMatchArray(['ok' => false, 'error' => 'twilio_not_configured']);
    Http::assertNothingSent();
});

it('uses Unifonic for WhatsApp with the AppSid and sender, and reads the Unifonic success code', function () {
    IntegrationSetting::updateOrCreate(['service' => 'whatsapp'], ['driver' => 'unifonic', 'config' => [
        'app_sid' => 'app-sid', 'sender' => 'StandardSchool',
    ]]);
    expect(Channels::for('whatsapp'))->toBeInstanceOf(UnifonicWhatsApp::class);

    Http::fake(['el.cloud.unifonic.com/*' => Http::response(['errorCode' => 'MSG-0000', 'data' => ['MessageID' => 'U-1']], 200)]);
    $result = Channels::for('whatsapp')->send('+971500000002', 'Hello');

    expect($result)->toMatchArray(['ok' => true, 'provider_message_id' => 'U-1']);
    Http::assertSent(fn ($r) => $r['AppSid'] === 'app-sid' && $r['SenderID'] === 'StandardSchool' && $r['Recipient'] === '971500000002');
});
