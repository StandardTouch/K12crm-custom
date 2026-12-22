<?php

use App\Models\Inquiry;
use App\Models\MarketingCampaign;
use App\Services\EventCapture;

// The array cache store resets the limiter counters between tests.

function rlApply(array $extra = []): array
{
    return array_merge(['parent_name' => 'P', 'child_name' => 'C', 'consent' => true], $extra);
}

function rlInquiries(int $schoolId): int
{
    return Inquiry::withoutGlobalScopes()->where('school_id', $schoolId)->count();
}

function rlEvent(App\Models\School $school): void
{
    inSchool($school, function () {
        $event = MarketingCampaign::create(['name' => 'Open day', 'type' => 'event', 'channel' => 'email', 'event_code' => 'open-day']);
        EventCapture::setPin($event, '2468');
    });
}

it('allows five public applications a minute, then refuses without creating an inquiry', function () {
    $school = makeSchool('rl');

    foreach (range(1, 5) as $i) {
        $this->post('/s/rl/apply', rlApply(['child_name' => "C{$i}", 'phone' => "+97150111220{$i}"]))->assertRedirect()->assertSessionHas('success');
    }
    // A capital in the URL must not start a new count.
    $this->post('/s/RL/apply', rlApply(['child_name' => 'C6']))->assertSessionHas('error', __('public.too_many'));

    expect(rlInquiries($school->id))->toBe(5);
});

it('keeps apply limits per school', function () {
    makeSchool('rl');
    $two = makeSchool('rl-two');

    foreach (range(1, 6) as $i) {
        $this->post('/s/rl/apply', rlApply(['child_name' => "C{$i}"]));
    }
    $this->post('/s/rl-two/apply', rlApply())->assertSessionHas('success');

    expect(rlInquiries($two->id))->toBe(1);
});

it('drops honeypot submissions without saying so', function () {
    $school = makeSchool('rl');

    $this->post('/s/rl/apply', rlApply(['website' => 'http://spam']))->assertRedirect('/s/rl/apply')->assertSessionHas('success');

    expect(rlInquiries($school->id))->toBe(0);
});

it('throttles the public assistant', function () {
    makeSchool('rl');

    foreach (range(1, 10) as $i) {
        $this->postJson('/s/rl/assistant', ['question' => 'fees'])->assertOk();
    }
    $this->postJson('/s/rl/assistant', ['question' => 'fees'])->assertStatus(429)->assertJson(['message' => __('public.too_many')]);
});

it('throttles kiosk PIN tries, the right PIN included', function () {
    rlEvent(makeSchool('rl'));

    foreach (range(1, 5) as $i) {
        $this->postJson('/s/rl/event/open-day/leave', ['pin' => '1111'])->assertStatus(422);
    }
    $this->postJson('/s/rl/event/open-day/leave', ['pin' => '1111'])->assertStatus(429);
    $this->postJson('/s/rl/event/open-day/leave', ['pin' => '2468'])->assertStatus(429);
});

it('keeps kiosk capture working for a busy tablet', function () {
    rlEvent(makeSchool('rl'));

    foreach (range(1, 20) as $i) {
        $this->postJson('/s/rl/event/open-day', rlApply(['client_ref' => "ref-{$i}", 'child_name' => "C{$i}", 'phone' => '+97150111'.(2000 + $i)]))->assertOk();
    }
});

it('throttles student sign-in for one account', function () {
    makeSchool('rl');
    $attempt = fn () => $this->post('/student/login', ['school' => 'rl', 'username' => 'nobody', 'password' => 'x']);

    foreach (range(1, 5) as $i) {
        $attempt();
    }
    $attempt()->assertSessionHasErrors(['username' => __('public.too_many')]);
});

it('throttles student sign-in by address when user names change', function () {
    makeSchool('rl');
    $attempt = fn (int $i) => $this->post('/student/login', ['school' => 'rl', 'username' => "user{$i}", 'password' => 'x']);

    foreach (range(1, 20) as $i) {
        $attempt($i);
    }
    $attempt(21)->assertSessionHasErrors(['username' => __('public.too_many')]);
});

it('throttles the reference and RSVP forms', function () {
    makeSchool('rl');

    foreach (range(1, 10) as $i) {
        $this->post('/s/rl/references/nope', []);
    }
    $this->post('/s/rl/alumni/rsvp/nope', [])->assertSessionHas('error', __('public.too_many'));
});
