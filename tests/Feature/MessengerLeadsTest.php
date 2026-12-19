<?php

use App\Models\Activity;
use App\Models\Inquiry;
use App\Models\IntegrationSetting;
use App\Models\WebhookEvent;
use App\Support\Tenant;

function messengerBody(array $messages): array
{
    $messaging = [];
    foreach ($messages as $m) {
        $messaging[] = [
            'sender' => ['id' => $m['psid']],
            'recipient' => ['id' => 'page-1'],
            'message' => array_filter(['mid' => $m['mid'], 'text' => $m['text'] ?? null, 'is_echo' => $m['is_echo'] ?? null]),
        ];
    }

    return ['object' => 'page', 'entry' => [['id' => 'page-1', 'messaging' => $messaging]]];
}

function postMessenger(string $slug, array $body, array $headers = []): \Illuminate\Testing\TestResponse
{
    return test()->call('POST', "/s/{$slug}/hooks/messenger", [], [], [], array_merge(['CONTENT_TYPE' => 'application/json'], $headers), json_encode($body));
}

it('answers the Messenger handshake only with the right verify token', function () {
    $school = makeSchool('msgr-verify');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'lead_ads', 'driver' => 'meta', 'config' => ['verify_token' => 'vt-m', 'app_secret' => 'sec']]);

    $this->get('/s/msgr-verify/hooks/messenger?hub.mode=subscribe&hub.verify_token=vt-m&hub.challenge=777')->assertOk()->assertSee('777');
    $this->get('/s/msgr-verify/hooks/messenger?hub.mode=subscribe&hub.verify_token=nope&hub.challenge=777')->assertForbidden();
});

it('refuses Messenger events when the connector is off or the signature is wrong', function () {
    $school = makeSchool('msgr-sig');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'lead_ads', 'driver' => 'meta', 'config' => ['app_secret' => 'sec']]);

    postMessenger('msgr-sig', messengerBody([['psid' => 'P1', 'mid' => 'm.1', 'text' => 'Hi']]), ['HTTP_X_HUB_SIGNATURE_256' => 'sha256=bad'])->assertForbidden();
    expect(WebhookEvent::count())->toBe(0)->and(Inquiry::count())->toBe(0);

    makeSchool('msgr-off');
    postMessenger('msgr-off', messengerBody([['psid' => 'P2', 'mid' => 'm.2', 'text' => 'Hi']]))->assertForbidden();
    expect(WebhookEvent::count())->toBe(0);
});

it('creates one lead per message id, and repeat deliveries create nothing new', function () {
    $school = makeSchool('msgr-lead');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'lead_ads', 'driver' => 'fake', 'config' => []]);

    $body = messengerBody([['psid' => 'PSID-9', 'mid' => 'mid.100', 'text' => 'Do you have places in Year 2?']]);
    postMessenger('msgr-lead', $body)->assertOk();
    postMessenger('msgr-lead', $body)->assertOk();

    $leads = Inquiry::where('source', 'messenger')->get();
    expect($leads)->toHaveCount(1)
        ->and($leads->first()->external_contact_id)->toBe('PSID-9')
        ->and(WebhookEvent::where('external_id', 'mid.100')->value('status'))->toBe('Done');
});

it('adds a later message from the same sender to the existing lead, not a new one', function () {
    $school = makeSchool('msgr-same');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'lead_ads', 'driver' => 'fake', 'config' => []]);

    postMessenger('msgr-same', messengerBody([['psid' => 'PSID-5', 'mid' => 'mid.1', 'text' => 'Hello']]))->assertOk();
    postMessenger('msgr-same', messengerBody([['psid' => 'PSID-5', 'mid' => 'mid.2', 'text' => 'What are the fees?']]))->assertOk();

    expect(Inquiry::where('source', 'messenger')->count())->toBe(1);
    expect(Activity::where('body', 'Messenger: What are the fees?')->count())->toBe(1);
});

it('skips the school\'s own replies and messages without text', function () {
    $school = makeSchool('msgr-echo');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'lead_ads', 'driver' => 'fake', 'config' => []]);

    postMessenger('msgr-echo', messengerBody([
        ['psid' => 'PSID-7', 'mid' => 'mid.echo', 'text' => 'Thanks for asking', 'is_echo' => true],
        ['psid' => 'PSID-7', 'mid' => 'mid.sticker'],
    ]))->assertOk()->assertJson(['queued' => 0]);

    expect(Inquiry::where('source', 'messenger')->count())->toBe(0)->and(WebhookEvent::count())->toBe(0);
});

it('keeps Messenger leads inside their own school', function () {
    $a = makeSchool('msgr-a');
    $b = makeSchool('msgr-b');
    Tenant::set($a);
    IntegrationSetting::create(['service' => 'lead_ads', 'driver' => 'fake', 'config' => []]);
    Tenant::set($b);
    IntegrationSetting::create(['service' => 'lead_ads', 'driver' => 'fake', 'config' => []]);

    Tenant::set($a);
    postMessenger('msgr-a', messengerBody([['psid' => 'SAME', 'mid' => 'x.1', 'text' => 'Hi from A']]))->assertOk();
    Tenant::set($b);
    postMessenger('msgr-b', messengerBody([['psid' => 'SAME', 'mid' => 'x.2', 'text' => 'Hi from B']]))->assertOk();

    expect(Inquiry::withoutGlobalScopes()->where('school_id', $a->id)->where('source', 'messenger')->count())->toBe(1)
        ->and(Inquiry::withoutGlobalScopes()->where('school_id', $b->id)->where('source', 'messenger')->count())->toBe(1);
});
