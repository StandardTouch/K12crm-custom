<?php

use App\Models\Activity;
use App\Models\Inquiry;
use App\Models\MarketingCampaign;
use App\Models\Touchpoint;
use App\Services\EventCapture;

beforeEach(function () {
    $this->school = makeSchool('expo');
    $this->other = makeSchool('expo-other');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->viewer = staffIn($this->school, 'Admissions officer', 'viewer@expo.test');
    $this->session = ['school_id' => $this->school->id];

    $this->event = inSchool($this->school, function () {
        $event = MarketingCampaign::create(['name' => 'Autumn open day', 'type' => 'event', 'channel' => 'email', 'event_code' => 'autumn-open-day', 'event_date' => '2026-09-12']);
        EventCapture::setPin($event, '2468');

        return $event;
    });
});

function kioskLead(string $ref, array $extra = []): array
{
    return array_merge([
        'client_ref' => $ref, 'parent_name' => 'Amina Khan', 'child_name' => 'Yusuf Khan',
        'phone' => '+971501112233', 'language' => 'en', 'consent' => true,
    ], $extra);
}

it('shows the kiosk page for an open event and not for an unknown or closed one', function () {
    $this->get('/s/expo/event/autumn-open-day')->assertOk();
    $this->get('/s/expo/event/no-such-event')->assertNotFound();

    inSchool($this->school, fn () => $this->event->update(['closed_at' => now()]));
    $this->get('/s/expo/event/autumn-open-day')->assertNotFound();
});

it('tags a captured lead with the event, records attribution, and logs it', function () {
    $this->postJson('/s/expo/event/autumn-open-day', kioskLead('dev-1'))->assertOk()->assertJson(['duplicate' => false]);

    $lead = Inquiry::withoutGlobalScopes()->where('school_id', $this->school->id)->where('source', 'open day')->first();
    expect($lead)->not->toBeNull()
        ->and($lead->utm_campaign)->toBe('Autumn open day')
        ->and($lead->client_ref)->toBe('dev-1');
    expect(Touchpoint::withoutGlobalScopes()->where('inquiry_id', $lead->id)->value('campaign'))->toBe('Autumn open day');
    expect(Activity::withoutGlobalScopes()->where('subject_id', $lead->id)->where('body', 'Captured at Autumn open day.')->exists())->toBeTrue();
});

it('creates nothing when the tablet resends the same lead', function () {
    $this->postJson('/s/expo/event/autumn-open-day', kioskLead('dev-2'))->assertOk();
    $this->postJson('/s/expo/event/autumn-open-day', kioskLead('dev-2'))->assertOk()->assertJson(['duplicate' => true]);

    expect(Inquiry::withoutGlobalScopes()->where('school_id', $this->school->id)->where('client_ref', 'dev-2')->count())->toBe(1);
});

it('refuses a lead without consent or a child name', function () {
    $this->postJson('/s/expo/event/autumn-open-day', kioskLead('dev-3', ['consent' => false]))->assertUnprocessable();
    $this->postJson('/s/expo/event/autumn-open-day', kioskLead('dev-4', ['child_name' => '']))->assertUnprocessable();
    expect(Inquiry::withoutGlobalScopes()->where('school_id', $this->school->id)->where('source', 'open day')->count())->toBe(0);
});

it('leaves the kiosk only with the right PIN', function () {
    $this->postJson('/s/expo/event/autumn-open-day/leave', ['pin' => '1111'])->assertStatus(422);
    $this->postJson('/s/expo/event/autumn-open-day/leave', ['pin' => '2468'])->assertOk()->assertJson(['ok' => true]);
});

it('keeps the PIN hashed and changes it only for staff who can edit marketing', function () {
    $stored = inSchool($this->school, fn () => $this->event->fresh()->pin_hash);
    expect($stored)->not->toBe('2468')->and(strlen($stored))->toBeGreaterThan(20);

    $this->actingAs($this->viewer)->withSession($this->session)->post('/marketing/events/'.$this->event->id.'/pin', ['pin' => '9999'])->assertForbidden();
    $this->actingAs($this->admin)->withSession($this->session)->post('/marketing/events/'.$this->event->id.'/pin', ['pin' => '9999'])->assertRedirect();
    expect(inSchool($this->school, fn () => EventCapture::checkPin($this->event->fresh(), '9999')))->toBeTrue();
});

it('creates an event for staff with a generated link and a PIN', function () {
    $this->actingAs($this->admin)->withSession($this->session)->post('/marketing/events', [
        'name' => 'Careers fair', 'event_date' => '2026-10-03', 'pin' => '1357',
    ])->assertRedirect();

    $event = inSchool($this->school, fn () => MarketingCampaign::where('name', 'Careers fair')->first());
    expect($event->type)->toBe('event')->and($event->event_code)->toStartWith('careers-fair-')
        ->and(inSchool($this->school, fn () => EventCapture::checkPin($event, '1357')))->toBeTrue();
    $this->get('/s/expo/event/'.$event->event_code)->assertOk();
});

it('keeps events inside their own school', function () {
    $this->postJson('/s/expo-other/event/autumn-open-day', kioskLead('dev-x'))->assertNotFound();
    expect(Inquiry::withoutGlobalScopes()->where('client_ref', 'dev-x')->count())->toBe(0);
});
