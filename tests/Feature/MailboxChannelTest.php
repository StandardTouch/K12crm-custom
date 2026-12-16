<?php

use App\Models\IntegrationSetting;
use App\Services\Channels\Channels;
use App\Services\Channels\GoogleWorkspaceMailbox;
use App\Services\Channels\MicrosoftMailbox;
use App\Services\Channels\SmtpMailbox;
use App\Support\Tenant;
use Illuminate\Support\Facades\Http;

it('uses the Google Workspace driver and threads the reply into the parent thread', function () {
    $school = makeSchool('mail-google');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'email', 'driver' => 'google', 'config' => ['access_token' => 'g-token', 'from' => 'admissions@school.test']]);
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'gm-1'], 200)]);

    $driver = Channels::for('email');
    $res = $driver->send('parent@example.test', 'Hello', ['in_reply_to' => '<a@x>', 'references' => '<a@x>', 'thread_ref' => 'thr-9']);

    expect($driver)->toBeInstanceOf(GoogleWorkspaceMailbox::class)->and($res)->toMatchArray(['ok' => true, 'provider_message_id' => 'gm-1']);
    Http::assertSent(fn ($req) => $req->data()['threadId'] === 'thr-9' && $req->hasHeader('Authorization', 'Bearer g-token'));
    Http::assertSent(function ($req) {
        $raw = base64_decode(strtr($req->data()['raw'], '-_', '+/'));

        return str_contains($raw, 'In-Reply-To: <a@x>') && str_contains($raw, 'References: <a@x>');
    });
});

it('uses the Microsoft 365 driver through Graph with threading headers', function () {
    $school = makeSchool('mail-ms');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'email', 'driver' => 'microsoft', 'config' => ['access_token' => 'ms-token', 'from' => 'admissions@school.test']]);
    Http::fake(['graph.microsoft.com/*' => Http::response([], 202)]);

    $res = Channels::for('email')->send('parent@example.test', 'Hello', ['in_reply_to' => '<b@x>']);

    expect(Channels::for('email'))->toBeInstanceOf(MicrosoftMailbox::class)->and($res['ok'])->toBeTrue();
    Http::assertSent(fn ($req) => str_contains($req->url(), 'graph.microsoft.com/v1.0/me/sendMail')
        && $req['message']['internetMessageHeaders'][0]['value'] === '<b@x>');
});

it('uses the SMTP driver with the school settings and reports a failure without throwing', function () {
    $school = makeSchool('mail-smtp');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'email', 'driver' => 'smtp', 'config' => ['host' => 'smtp.invalid.test', 'port' => 587, 'from' => 'admissions@school.test']]);

    $driver = Channels::for('email');
    $res = $driver->send('parent@example.test', 'Hello', []);

    expect($driver)->toBeInstanceOf(SmtpMailbox::class)->and($res['ok'])->toBeFalse()->and($res['error'])->toBe('smtp_failed');
});

it('stores channel secrets encrypted, never in plain text in the database', function () {
    $school = makeSchool('mail-secret');
    $staff = staffIn($school, 'School administrator');
    $this->actingAs($staff)->withSession(['school_id' => $school->id])
        ->post('/settings/channel', ['service' => 'email', 'driver' => 'google', 'access_token' => 'super-secret-token', 'from' => 'a@school.test'])
        ->assertRedirect();

    $raw = \DB::table('integration_settings')->where('service', 'email')->value('config');
    expect($raw)->not->toContain('super-secret-token');
    Tenant::set($school);
    expect(IntegrationSetting::where('service', 'email')->first()->config['access_token'])->toBe('super-secret-token');
});

it('refuses a driver that does not belong to the channel, and users without settings rights', function () {
    $school = makeSchool('mail-guard');
    $admin = staffIn($school, 'School administrator');
    $officer = staffIn($school, 'Admissions officer');

    $this->actingAs($admin)->withSession(['school_id' => $school->id])
        ->post('/settings/channel', ['service' => 'whatsapp', 'driver' => 'google'])->assertStatus(422);
    $this->actingAs($officer)->withSession(['school_id' => $school->id])
        ->post('/settings/channel', ['service' => 'email', 'driver' => 'smtp'])->assertForbidden();
});

it('forecast backtest runs and says probabilities stay hidden on a small sample', function () {
    $school = makeSchool('mail-backtest');
    Tenant::set($school);
    inquiryIn($school);
    Tenant::clear();

    $this->artisan('forecast:backtest', ['--school' => $school->id, '--days' => 0])
        ->expectsOutputToContain('Sample too small')
        ->assertExitCode(0);
});

it('stops model calls once the monthly spend cap is reached, and records the cost of each call', function () {
    $school = makeSchool('ai-cap');
    config(['services.openrouter.key' => 'server-key']);
    Tenant::set($school);
    $school->update(['settings' => array_replace($school->settings ?? [], ['ai' => ['enabled' => true, 'provider' => 'openrouter', 'features' => ['briefing' => true], 'spend_cap_usd' => 1.0]])]);
    Tenant::set($school->fresh());
    $lead = inquiryIn($school);
    Http::fake(['openrouter.ai/*' => Http::response(['choices' => [['message' => ['content' => 'Tier Warm.']]], 'usage' => ['cost' => 0.4]])]);

    $first = \App\Services\AiSales\Coach::briefing($lead);
    expect($first['mode'])->toBe('llm')
        ->and(\App\Models\AiAction::latest('id')->first()->cost)->toEqualWithDelta(0.4, 0.0001);

    \App\Models\AiAction::query()->update(['cost' => 1.5]); // month is now over the cap
    Http::fake(['openrouter.ai/*' => Http::response(['choices' => [['message' => ['content' => 'x']]]])]);
    $second = \App\Services\AiSales\Coach::briefing($lead);

    expect($second['mode'])->toBe('rules');
    Http::assertSentCount(0);
});

it('uses the school\'s own OpenRouter key when one is saved, encrypted', function () {
    $school = makeSchool('ai-ownkey');
    $staff = staffIn($school, 'School administrator');
    $this->actingAs($staff)->withSession(['school_id' => $school->id])
        ->post('/settings/ai/spend', ['openrouter_key' => 'sk-or-school-123', 'spend_cap_usd' => 50])->assertRedirect();

    $raw = \DB::table('schools')->where('id', $school->id)->value('settings');
    expect($raw)->not->toContain('sk-or-school-123');
    Tenant::set($school->fresh());
    expect(\App\Services\Ai::openrouterKey($school->fresh()))->toBe('sk-or-school-123');
});
