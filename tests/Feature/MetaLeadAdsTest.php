<?php

use App\Models\Inquiry;
use App\Models\IntegrationSetting;
use App\Models\WebhookEvent;
use App\Services\LeadIntake;
use App\Support\Tenant;
use Illuminate\Support\Facades\Mail;

function leadgenBody(string $leadgenId): array
{
    return ['object' => 'page', 'entry' => [['id' => 'p1', 'changes' => [['field' => 'leadgen', 'value' => ['leadgen_id' => $leadgenId, 'form_id' => 'f1', 'page_id' => 'p1']]]]]];
}

it('answers the Meta handshake only with the right verify token', function () {
    $school = makeSchool('meta-verify');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'lead_ads', 'driver' => 'meta', 'config' => ['verify_token' => 'vt-1', 'app_secret' => 'sec']]);

    $this->get('/s/meta-verify/hooks/meta-leads?hub.mode=subscribe&hub.verify_token=vt-1&hub.challenge=12345')->assertOk()->assertSee('12345');
    $this->get('/s/meta-verify/hooks/meta-leads?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=12345')->assertForbidden();
});

it('refuses a webhook whose signature does not match the app secret', function () {
    $school = makeSchool('meta-sig');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'lead_ads', 'driver' => 'meta', 'config' => ['app_secret' => 'sec']]);

    $body = json_encode(leadgenBody('L-1'));
    $this->call('POST', '/s/meta-sig/hooks/meta-leads', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=bad'], $body)->assertForbidden();
    expect(WebhookEvent::count())->toBe(0);
});

it('creates one silent lead per leadgen id, even when Meta resends it', function () {
    Mail::fake();
    $school = makeSchool('meta-lead');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'lead_ads', 'driver' => 'fake', 'config' => []]);

    $body = json_encode(leadgenBody('L-42'));
    $this->call('POST', '/s/meta-lead/hooks/meta-leads', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertOk();
    $this->call('POST', '/s/meta-lead/hooks/meta-leads', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertOk();

    $inquiries = Inquiry::where('source', 'meta-lead-ad')->get();
    expect($inquiries)->toHaveCount(1)
        ->and($inquiries->first()->phone)->toBe('+966501234567')
        ->and(WebhookEvent::where('external_id', 'L-42')->value('status'))->toBe('Done');
    Mail::assertNothingSent();
    expect(\App\Models\Message::where('channel', 'email')->count())->toBe(0);
});

it('normalises Saudi and UAE numbers and refuses junk', function () {
    expect(LeadIntake::normalisePhone('05 0123 4567', 'SA'))->toBe('+966501234567')
        ->and(LeadIntake::normalisePhone('05 0123 4567', 'AE'))->toBe('+971501234567')
        ->and(LeadIntake::normalisePhone('+971 50 123 4567'))->toBe('+971501234567')
        ->and(LeadIntake::normalisePhone('0097165551234'))->toBe('+97165551234')
        ->and(LeadIntake::normalisePhone('12'))->toBeNull()
        ->and(LeadIntake::normalisePhone(null))->toBeNull();
});

it('refuses leads on a school that has not set up the connector', function () {
    makeSchool('meta-off');
    Tenant::set(\App\Models\School::where('slug', 'meta-off')->first());

    $body = json_encode(leadgenBody('L-off'));
    $this->call('POST', '/s/meta-off/hooks/meta-leads', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertForbidden();
    expect(WebhookEvent::count())->toBe(0)->and(Inquiry::count())->toBe(0);
});
