<?php

use App\Models\IntegrationSetting;
use App\Models\Inquiry;
use App\Models\WebhookEvent;
use App\Support\Tenant;

function socialPost(string $slug, string $provider, array $body, ?string $secret)
{
    $headers = $secret === null ? [] : ['X-Lead-Secret' => $secret];

    return test()->call('POST', "/s/{$slug}/hooks/social-leads/{$provider}", [], [], [], ['CONTENT_TYPE' => 'application/json'] + collect($headers)->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all(), json_encode($body));
}

it('refuses a Snapchat or TikTok lead without the saved secret for that platform', function () {
    $school = makeSchool('sl-key');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'lead_ads', 'driver' => 'meta', 'config' => ['snapchat_secret' => 'sc-1', 'tiktok_secret' => 'tt-1']]);

    socialPost('sl-key', 'snapchat', ['lead_id' => 'S1', 'full_name' => 'A'], 'tt-1')->assertForbidden();
    socialPost('sl-key', 'snapchat', ['lead_id' => 'S1', 'full_name' => 'A'], null)->assertForbidden();
    expect(Inquiry::count())->toBe(0);
});

it('creates one silent lead per platform lead id, from a flat or user_info layout', function () {
    $school = makeSchool('sl-lead');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'lead_ads', 'driver' => 'meta', 'config' => ['snapchat_secret' => 'sc-2', 'tiktok_secret' => 'tt-2']]);

    socialPost('sl-lead', 'tiktok', ['lead_id' => 'T9', 'user_info' => ['name' => 'Sara Ali', 'phone_number' => '+966501111111'], 'campaign_id' => 'C1'], 'tt-2')->assertOk();
    socialPost('sl-lead', 'tiktok', ['lead_id' => 'T9', 'user_info' => ['name' => 'Sara Ali', 'phone_number' => '+966501111111']], 'tt-2')->assertOk();
    socialPost('sl-lead', 'snapchat', ['lead_id' => 'S9', 'fields' => [['name' => 'full_name', 'value' => 'Omar'], ['name' => 'phone', 'value' => '+966502222222']]], 'sc-2')->assertOk();

    expect(WebhookEvent::where('provider', 'tiktok-leads')->count())->toBe(1)
        ->and(Inquiry::where('source', 'tiktok-lead-form')->count())->toBe(1)
        ->and(Inquiry::where('source', 'snapchat-lead-form')->count())->toBe(1);
});

it('refuses an unknown platform in the URL', function () {
    $school = makeSchool('sl-bad');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'lead_ads', 'driver' => 'meta', 'config' => ['snapchat_secret' => 'sc-3']]);

    socialPost('sl-bad', 'myspace', ['lead_id' => 'X'], 'sc-3')->assertNotFound();
});
