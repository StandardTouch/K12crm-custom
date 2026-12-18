<?php

use App\Models\IntegrationSetting;
use App\Models\Inquiry;
use App\Models\WebhookEvent;
use App\Support\Tenant;

function googlePayload(string $leadId, string $key = 'gk-1'): string
{
    return json_encode([
        'google_key' => $key, 'lead_id' => $leadId, 'form_id' => 'f-9', 'campaign_id' => 'c-4',
        'user_column_data' => [
            ['column_id' => 'FULL_NAME', 'string_value' => 'Huda Saleh'],
            ['column_id' => 'PHONE_NUMBER', 'string_value' => '+971 50 555 0101'],
            ['column_id' => 'EMAIL', 'string_value' => 'huda@example.test'],
        ],
    ]);
}

it('refuses a Google lead form with a wrong key, and when no key is saved', function () {
    $school = makeSchool('g-key');
    Tenant::set($school);

    $this->call('POST', '/s/g-key/hooks/google-leads', [], [], [], ['CONTENT_TYPE' => 'application/json'], googlePayload('L1'))->assertForbidden();

    IntegrationSetting::create(['service' => 'lead_ads', 'driver' => 'meta', 'config' => ['google_key' => 'gk-1']]);
    $this->call('POST', '/s/g-key/hooks/google-leads', [], [], [], ['CONTENT_TYPE' => 'application/json'], googlePayload('L1', 'wrong'))->assertForbidden();
    expect(Inquiry::count())->toBe(0);
});

it('creates one silent lead per Google lead id, with the campaign kept', function () {
    $school = makeSchool('g-lead');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'lead_ads', 'driver' => 'meta', 'config' => ['google_key' => 'gk-1']]);

    $body = googlePayload('L77');
    $this->call('POST', '/s/g-lead/hooks/google-leads', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertOk();
    $this->call('POST', '/s/g-lead/hooks/google-leads', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertOk();

    $lead = Inquiry::where('source', 'google-lead-form')->get();
    expect($lead)->toHaveCount(1)
        ->and($lead->first()->utm_campaign)->toBe('google-c-4')
        ->and(WebhookEvent::where('provider', 'google-leads')->count())->toBe(1);
});
