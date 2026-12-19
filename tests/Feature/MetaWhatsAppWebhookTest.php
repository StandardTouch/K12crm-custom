<?php

use App\Models\IntegrationSetting;
use App\Models\Inquiry;
use App\Models\Message;
use App\Models\WebhookEvent;
use App\Services\Messaging;
use App\Support\Tenant;

function waBody(array $change): string
{
    return json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => $change]]]]]);
}

function signed(string $body, string $secret): string
{
    return 'sha256='.hash_hmac('sha256', $body, $secret);
}

it('answers the WhatsApp handshake only with the right verify token', function () {
    $school = makeSchool('wa-verify');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'whatsapp', 'driver' => 'meta_cloud', 'config' => ['verify_token' => 'wa-1', 'app_secret' => 's']]);

    $this->get('/s/wa-verify/hooks/meta-whatsapp?hub.mode=subscribe&hub.verify_token=wa-1&hub.challenge=777')->assertOk()->assertSee('777');
    $this->get('/s/wa-verify/hooks/meta-whatsapp?hub.mode=subscribe&hub.verify_token=nope&hub.challenge=777')->assertForbidden();
});

it('refuses WhatsApp events with a bad signature, and when no secret is saved', function () {
    $school = makeSchool('wa-sig');
    Tenant::set($school);
    $body = waBody(['messages' => [['id' => 'wamid.1', 'from' => '966501234567', 'type' => 'text', 'text' => ['body' => 'Hi']]]]);

    $this->call('POST', '/s/wa-sig/hooks/meta-whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=x'], $body)->assertForbidden();
    expect(WebhookEvent::count())->toBe(0);
});

it('stores an inbound message from a known parent once, even when Meta resends it', function () {
    $school = makeSchool('wa-in');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'whatsapp', 'driver' => 'meta_cloud', 'config' => ['app_secret' => 'sec']]);
    $inquiry = inquiryIn($school, ['phone' => '+966501234567']);
    $body = waBody(['messages' => [['id' => 'wamid.9', 'from' => '966501234567', 'type' => 'text', 'text' => ['body' => 'When is the tour?']]]]);
    $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => signed($body, 'sec')];

    $this->call('POST', '/s/wa-in/hooks/meta-whatsapp', [], [], [], $headers, $body)->assertOk();
    $this->call('POST', '/s/wa-in/hooks/meta-whatsapp', [], [], [], $headers, $body)->assertOk();

    expect(Message::where('channel', 'whatsapp')->where('direction', 'in')->where('subject_id', $inquiry->id)->count())->toBe(1)
        ->and(Inquiry::count())->toBe(1);
});

it('makes a silent lead from an unknown number and sends nothing back', function () {
    $school = makeSchool('wa-new');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'whatsapp', 'driver' => 'meta_cloud', 'config' => ['app_secret' => 'sec']]);
    $body = waBody(['messages' => [['id' => 'wamid.new', 'from' => '971501112233', 'type' => 'text', 'text' => ['body' => 'Hello']]]]);

    $this->call('POST', '/s/wa-new/hooks/meta-whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => signed($body, 'sec')], $body)->assertOk();

    expect(Inquiry::where('source', 'whatsapp')->count())->toBe(1)
        ->and(Message::where('direction', 'out')->count())->toBe(0);
});

it('moves an outbound WhatsApp message to Read when Meta reports it', function () {
    $school = makeSchool('wa-status');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'whatsapp', 'driver' => 'meta_cloud', 'config' => ['app_secret' => 'sec']]);
    $msg = Message::create(['channel' => 'whatsapp', 'direction' => 'out', 'body' => 'Hi', 'to_address' => '+966501234567', 'status' => 'Sent', 'provider_message_id' => 'wamid.out1']);
    $body = waBody(['statuses' => [['id' => 'wamid.out1', 'status' => 'read']]]);

    $this->call('POST', '/s/wa-status/hooks/meta-whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => signed($body, 'sec')], $body)->assertOk();

    expect($msg->fresh()->status)->toBe('Read');
});

it('sends WhatsApp through the channel driver and keeps the provider id', function () {
    $school = makeSchool('wa-send');
    Tenant::set($school);

    $msg = Messaging::send('whatsapp', null, '+966501234567', 'Message', 'Your tour is booked');

    expect($msg->provider_message_id)->toStartWith('fake_')->and($msg->status)->toBe('Sent');
});

it('sends SMS through the channel layer, which is fake until a provider is built', function () {
    $school = makeSchool('sms-send');
    Tenant::set($school);

    $msg = Messaging::send('sms', null, '+966501234567', 'Message', 'Your OTP is 123456');

    expect($msg->provider_message_id)->toStartWith('fake_')->and($msg->status)->toBe('Sent');
});
