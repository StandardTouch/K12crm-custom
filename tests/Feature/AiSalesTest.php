<?php

use App\Models\AiAction;
use App\Models\AiScheduledSend;
use App\Models\AutopilotChannel;
use App\Models\ContactPreference;
use App\Models\HermesProfile;
use App\Models\Inquiry;
use App\Models\LeadForecast;
use App\Models\LeadMemory;
use App\Models\School;
use App\Models\Tag;
use App\Models\TagSuggestion;
use App\Services\AiSales\AiGateway;
use App\Services\AiSales\Autopilot;
use App\Services\AiSales\Forecast;
use App\Services\AiSales\Hermes;
use App\Services\AiSales\Memory;
use App\Services\AiSales\SendPolicy;
use App\Services\AiSales\Tags;
use App\Services\Ai;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

/** Turns the AI engine on for a school with the given feature switches. */
function aiOn(School $school, array $features = [], array $extra = []): void
{
    $school->update(['settings' => array_replace($school->settings ?? [], ['ai' => array_merge([
        'enabled' => true, 'coach' => false, 'records' => false, 'provider' => 'anthropic', 'model' => null,
        'features' => array_fill_keys(array_keys(Ai::FEATURES), false),
    ], ['features' => array_merge(array_fill_keys(array_keys(Ai::FEATURES), false), array_fill_keys($features, true))], $extra)])]);
    Tenant::set($school->fresh());
}

it('keeps every AI feature off by default, with rules and canned text instead', function () {
    $school = makeSchool('ai-default');
    $staff = staffIn($school, 'Admissions manager');
    $lead = inquiryIn($school);
    Tenant::set($school);

    expect(Ai::feature('briefing'))->toBeFalse();
    $res = Ai::usingLlm();
    expect($res)->toBeFalse();

    $out = \App\Services\AiSales\Coach::briefing($lead);
    expect($out['mode'])->toBe('off')->and($out['action'])->toBeNull();
    expect(AiAction::count())->toBe(0);
});

it('does not call the model when the master switch is on but the feature switch is off', function () {
    $school = makeSchool('ai-feature-off');
    $staff = staffIn($school, 'Admissions manager');
    config(['services.anthropic.key' => 'test-key']);
    Http::fake();
    aiOn($school, []); // master on, no feature
    $lead = inquiryIn($school);

    \App\Services\AiSales\Coach::briefing($lead);

    Http::assertNothingSent();
    expect(Ai::feature('briefing'))->toBeFalse();
});

it('records what was sent to the model when a feature is on, and sends nothing identifying without the records switch', function () {
    $school = makeSchool('ai-minimise');
    $staff = staffIn($school, 'Admissions manager');
    config(['services.anthropic.key' => 'test-key']);
    Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['text' => 'Tier Warm.']]])]);
    aiOn($school, ['briefing']);
    $lead = inquiryIn($school, ['child_name' => 'Secret Child', 'parent_name' => 'Secret Parent']);

    $out = \App\Services\AiSales\Coach::briefing($lead);

    expect($out['mode'])->toBe('llm');
    $action = AiAction::latest('id')->first();
    expect($action->fields_sent)->not->toContain('child_first_name')
        ->and($action->purpose)->toBe('briefing')
        ->and($action->engine)->toBe('direct');
    Http::assertSent(fn ($req) => !str_contains(json_encode($req->data()), 'Secret'));
});

it('turns the engine off and stops queued autopilot sends with the reason recorded', function () {
    $school = makeSchool('ai-off-stops');
    $staff = staffIn($school, 'Admissions manager');
    aiOn($school, ['autopilot']);
    $lead = inquiryIn($school, ['phone' => '0501112222']);
    Tenant::set($school);
    $ch = Autopilot::enable($lead, 'whatsapp', $staff->id);
    Autopilot::plan($ch);
    expect(AiScheduledSend::where('status', 'Scheduled')->count())->toBeGreaterThan(0);

    Autopilot::stopAll('engine_off');

    expect(AiScheduledSend::where('status', 'Scheduled')->count())->toBe(0)
        ->and(AiScheduledSend::where('cancel_reason', 'engine_off')->exists())->toBeTrue()
        ->and($ch->fresh()->state)->toBe('Paused');
});

it('enables autopilot per lead and channel only, never for a sibling or another channel', function () {
    $school = makeSchool('ai-scope');
    $staff = staffIn($school, 'Admissions manager');
    aiOn($school, ['autopilot']);
    Tenant::set($school);
    $a = inquiryIn($school, ['phone' => '0501000001', 'email' => 'a@example.test']);
    $b = inquiryIn($school, ['phone' => '0501000002', 'email' => 'b@example.test']);

    Autopilot::enable($a, 'whatsapp', $staff->id);

    expect(AutopilotChannel::where('inquiry_id', $a->id)->where('channel', 'whatsapp')->where('state', 'Active')->exists())->toBeTrue()
        ->and(AutopilotChannel::where('inquiry_id', $a->id)->where('channel', 'email')->exists())->toBeFalse()
        ->and(AutopilotChannel::where('inquiry_id', $b->id)->exists())->toBeFalse();
});

it('a parent opt-out wins: STOP pauses every channel for that contact', function () {
    $school = makeSchool('ai-optout');
    $staff = staffIn($school, 'Admissions manager');
    aiOn($school, ['autopilot']);
    Tenant::set($school);
    $lead = inquiryIn($school, ['phone' => '0501333333']);
    $ch = Autopilot::enable($lead, 'whatsapp', $staff->id);

    Autopilot::inbound($lead, 'whatsapp', 'Please stop messaging me');

    expect(ContactPreference::where('contact', '0501333333')->where('kind', 'opt_out')->exists())->toBeTrue()
        ->and($ch->fresh()->state)->toBe('Off');
    expect(SendPolicy::check($ch->fresh())[1])->toBe('opted_out');
});

it('blocks sends on Friday for a Saudi school and outside 8am to 8pm, and lets the school change those limits', function () {
    $school = makeSchool('ai-sa');
    $staff = staffIn($school, 'Admissions manager');
    $school->update(['country' => 'SA', 'timezone' => 'Asia/Riyadh']);
    aiOn($school, ['autopilot']);
    Tenant::set($school->fresh());
    $lead = inquiryIn($school, ['phone' => '0505555555']);
    $ch = Autopilot::enable($lead, 'whatsapp', $staff->id);
    \App\Models\Message::create(['channel' => 'whatsapp', 'direction' => 'in', 'subject_type' => $lead->getMorphClass(), 'subject_id' => $lead->id, 'body' => 'hi', 'status' => 'Read']);

    $friday = Carbon::parse('2026-12-18 10:00', 'Asia/Riyadh'); // Friday
    $late = Carbon::parse('2026-12-14 22:00', 'Asia/Riyadh'); // Monday night
    $monday = Carbon::parse('2026-12-14 10:00', 'Asia/Riyadh');

    expect(SendPolicy::check($ch, $friday)[1])->toBe('blocked_day')
        ->and(SendPolicy::check($ch, $late)[1])->toBe('outside_hours')
        ->and(SendPolicy::check($ch, $monday)[0])->toBeTrue();

    $school->update(['settings' => array_replace($school->settings, ['ai' => array_merge($school->settings['ai'], ['autopilot' => ['blocked_days' => []]])])]);
    Tenant::set($school->fresh());
    Carbon::setTestNow($friday);
    \App\Models\Message::create(['channel' => 'whatsapp', 'direction' => 'in', 'subject_type' => $lead->getMorphClass(), 'subject_id' => $lead->id, 'body' => 'hi', 'status' => 'Read']);
    expect(SendPolicy::check($ch, $friday)[0])->toBeTrue();
    Carbon::setTestNow();
});

it('re-checks the policy at send time and does not send twice', function () {
    $school = makeSchool('ai-sendtime');
    $staff = staffIn($school, 'Admissions manager');
    aiOn($school, ['autopilot']);
    Tenant::set($school);
    $lead = inquiryIn($school, ['phone' => '0506666666']);
    $ch = Autopilot::enable($lead, 'whatsapp', $staff->id);
    \App\Models\Message::create(['channel' => 'whatsapp', 'direction' => 'in', 'subject_type' => $lead->getMorphClass(), 'subject_id' => $lead->id, 'body' => 'hi', 'status' => 'Read']);
    $due = AiScheduledSend::create(['inquiry_id' => $lead->id, 'autopilot_channel_id' => $ch->id, 'plan_step' => 1, 'body' => 'Hello',
        'send_at' => now()->subMinute(), 'valid_until' => now()->addHour()]);

    Carbon::setTestNow(now()->startOfDay()->setHour(12)); // inside hours (school tz is Dubai, so noon UTC is within 8-20)
    $first = Autopilot::sendDue();
    $second = Autopilot::sendDue();
    Carbon::setTestNow();

    expect($first + $second)->toBeLessThanOrEqual(1)
        ->and(\App\Models\Message::where('idempotency_key', 'ap:'.$due->id)->count())->toBeLessThanOrEqual(1);
});

it('a staff reply takes over: autopilot pauses for that lead', function () {
    $school = makeSchool('ai-takeover');
    $staff = staffIn($school, 'Admissions manager');
    aiOn($school, ['autopilot']);
    Tenant::set($school);
    $lead = inquiryIn($school, ['phone' => '0507777777']);
    $ch = Autopilot::enable($lead, 'whatsapp', $staff->id);

    Autopilot::takeover($lead, $staff->id);

    expect($ch->fresh()->state)->toBe('Handed over')->and($ch->fresh()->pause_reason)->toBe('staff_took_over');
});

it('a handover word from the parent moves the channel to Needs review', function () {
    $school = makeSchool('ai-handover');
    $staff = staffIn($school, 'Admissions manager');
    aiOn($school, ['autopilot']);
    Tenant::set($school);
    $lead = inquiryIn($school, ['phone' => '0508888888']);
    $ch = Autopilot::enable($lead, 'whatsapp', $staff->id);

    Autopilot::inbound($lead, 'whatsapp', 'I want a refund');

    expect($ch->fresh()->state)->toBe('Needs review');
});

it('lead memory: AI facts stay unconfirmed, and a staff edit supersedes without overwriting', function () {
    $school = makeSchool('ai-memory');
    $staff = staffIn($school, 'Admissions manager');
    Tenant::set($school);
    $lead = inquiryIn($school);
    $ai = Memory::add($lead->id, 'fact', 'Has a sibling', 'ai');
    expect($ai->status)->toBe('unconfirmed');

    $new = Memory::edit($ai, 'Has two siblings', $staff->id);

    expect($ai->fresh()->status)->toBe('superseded')
        ->and($ai->fresh()->superseded_by)->toBe($new->id)
        ->and($new->status)->toBe('confirmed')
        ->and(LeadMemory::count())->toBe(2);
});

it('tag suggestions from AI apply only after staff approve them', function () {
    $school = makeSchool('ai-tags');
    $staff = staffIn($school, 'Admissions manager');
    aiOn($school, ['tasks_tags_facts']);
    Tenant::set($school);
    Tags::seedStarters();
    $lead = inquiryIn($school, ['message' => 'What is the fee for the bus?']);

    Tags::suggest($lead);
    $s = TagSuggestion::where('inquiry_id', $lead->id)->where('status', 'pending')->firstOrFail();

    expect(\DB::table('taggables')->where('taggable_id', $lead->id)->exists())->toBeFalse();

    Tags::decide($s, true, $staff->id);

    expect(\DB::table('taggables')->where('taggable_id', $lead->id)->where('source', 'ai_approved')->exists())->toBeTrue();
});

it('forecast v1 never shows a probability and asks one missing question', function () {
    $school = makeSchool('ai-forecast');
    $staff = staffIn($school, 'Admissions manager');
    aiOn($school, ['forecast']);
    Tenant::set($school);
    $lead = inquiryIn($school);

    $f = Forecast::compute($lead);

    expect($f->probability)->toBeNull()
        ->and($f->missing_question)->not->toBeNull()
        ->and(in_array($f->tier, ['Hot', 'Warm', 'Cool', 'Cold', 'Unknown'], true))->toBeTrue();
});

it('Hermes profile is Ready only after an authenticated check; a failed check leaves Needs attention and a retry reuses the profile', function () {
    $school = makeSchool('ai-hermes');
    $staff = staffIn($school, 'Admissions manager');
    Tenant::set($school);
    Hermes::saveConfig($school, ['base_url' => 'https://hermes.example.test', 'admin_key' => 'admin-secret', 'route_pattern' => '/p/school-{id}/v1']);
    Http::fake([
        'hermes.example.test/admin/profiles' => Http::sequence()->push(['ok' => true], 201)->push(['ok' => true], 409),
        '*/health' => Http::sequence()->push(['error' => 'x'], 401)->push(['ok' => true], 200),
    ]);

    Hermes::provision($school->fresh());
    $p = HermesProfile::withoutGlobalScopes()->where('school_id', $school->id)->firstOrFail();
    expect($p->status)->toBe('Needs attention');

    Hermes::provision($school->fresh());

    $again = HermesProfile::withoutGlobalScopes()->where('school_id', $school->id)->get();
    expect($again)->toHaveCount(1)->and($again->first()->status)->toBe('Ready')->and($again->first()->attempts)->toBe(2);
});

it('does not provision Hermes when no connection details are set, and the school stays on the direct engine', function () {
    $school = makeSchool('ai-no-hermes');
    $staff = staffIn($school, 'Admissions manager');
    Tenant::set($school);

    expect(Hermes::provision($school))->toBeNull()
        ->and(AiGateway::engine()->name())->not->toBe('hermes');
});

it('keeps the AI sales leads board and queue inside the current school', function () {
    $a = makeSchool('ai-iso-a');
    $b = makeSchool('ai-iso-b');
    $userA = staffIn($a, 'Admissions manager');
    $inqB = inquiryIn($b, ['child_name' => 'Other School Child']);
    aiOn($a, ['queue']);

    $this->actingAs($userA)->withSession(['school_id' => $a->id])->get('/inquiries/'.$inqB->id.'/workspace')->assertNotFound();
    $this->actingAs($userA)->withSession(['school_id' => $a->id])->get('/leads')->assertOk()->assertDontSee('Other School Child');
});

it('the server refuses an AI call when the feature is off, even for a user with the permission', function () {
    $school = makeSchool('ai-server-gate');
    $user = staffIn($school, 'Admissions manager');
    $lead = inquiryIn($school);
    aiOn($school, []); // master on, feature off

    $this->actingAs($user)->withSession(['school_id' => $school->id])
        ->postJson('/inquiries/'.$lead->id.'/ai/briefing')->assertForbidden();
});

it('connects with only the school key, sends the Cloudflare Access token on every call, and stores the secret encrypted', function () {
    $school = makeSchool('ai-hermes-cf');
    Tenant::set($school);
    Hermes::saveConfig($school, ['base_url' => 'https://hermes.example.test', 'school_key' => 'school-secret', 'cf_client_id' => 'cf-id.access', 'cf_client_secret' => 'cf-secret']);
    Http::fake(['*/health' => Http::response(['ok' => true], 200)]);

    $p = Hermes::provision($school->fresh());

    expect($p->status)->toBe('Ready')
        ->and($p->api_key)->toBe('school-secret')
        ->and($school->fresh()->setting('hermes.cf_client_secret'))->not->toBe('cf-secret');
    Http::assertSent(fn ($r) => str_contains($r->url(), '/health')
        && $r->header('CF-Access-Client-Id')[0] === 'cf-id.access'
        && $r->header('CF-Access-Client-Secret')[0] === 'cf-secret'
        && $r->header('Authorization')[0] === 'Bearer school-secret');
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/admin/profiles'));
});

it('a school can use its own Cloudflare token, and the shared one is only a fallback', function () {
    config(['services.hermes.cf_access_client_id' => 'shared-id', 'services.hermes.cf_access_client_secret' => 'shared-secret']);
    $school = makeSchool('ai-hermes-cf-own');
    Tenant::set($school);
    Hermes::saveConfig($school, ['base_url' => 'https://hermes.example.test', 'school_key' => 'school-secret']);
    expect(Hermes::config($school)['cf_client_id'])->toBe('shared-id');

    Hermes::saveConfig($school, ['cf_client_id' => 'own-id', 'cf_client_secret' => 'own-secret']);
    $c = Hermes::config($school->fresh());
    expect($c['cf_client_id'])->toBe('own-id')->and($c['cf_client_secret'])->toBe('own-secret');
});

it('builds the Hermes route from the school ref, which defaults to the school slug or the known pilot id', function () {
    $school = makeSchool('al-basma');
    Tenant::set($school);
    Hermes::saveConfig($school, ['base_url' => 'https://hermes.example.test', 'school_key' => 'school-secret']);
    Http::fake(['*/health' => Http::response(['ok' => true], 200)]);

    $p = Hermes::provision($school->fresh());

    expect(Hermes::config($school->fresh())['school_ref'])->toBe('pilot-a')
        ->and($p->endpoint)->toBe('https://hermes.example.test/p/school-pilot-a/v1');
});
