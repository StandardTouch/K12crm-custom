<?php

use App\Models\Alumnus;
use App\Models\AlumniEvent;
use App\Models\AlumniEventInvite;
use App\Models\Message;
use App\Models\Tag;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->school = makeSchool('alumni-events');
    $this->admin = staffIn($this->school, 'School administrator', 'admin@alumni-events.test');
    $this->finance = staffIn($this->school, 'Finance officer', 'fin@alumni-events.test');
    $this->session = ['school_id' => $this->school->id];
    $this->base = '/s/'.$this->school->slug;

    Tenant::set($this->school);
    $this->inside = Alumnus::create(['name' => 'Leila Naser', 'leaving_year' => 2020, 'contact_email' => 'leila@example.test', 'contact_consent' => true]);
    Alumnus::create(['name' => 'No Consent', 'leaving_year' => 2020, 'contact_email' => 'quiet@example.test', 'contact_consent' => false]);
    Alumnus::create(['name' => 'No Email', 'leaving_year' => 2020, 'contact_consent' => true]);
    Alumnus::create(['name' => 'Later Year', 'leaving_year' => 2024, 'contact_email' => 'later@example.test', 'contact_consent' => true]);
    $tag = Tag::create(['name' => 'Choir', 'colour' => '#8E3A9D']);
    DB::table('taggables')->insert([
        'school_id' => $this->school->id, 'tag_id' => $tag->id, 'taggable_type' => $this->inside->getMorphClass(),
        'taggable_id' => $this->inside->id, 'source' => 'staff', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->tag = $tag;
    Tenant::clear();
});

function eventFor(array $extra = []): AlumniEvent
{
    Tenant::set(test()->school);
    $event = AlumniEvent::create(array_merge([
        'title' => 'Alumni evening', 'starts_at' => now()->addMonths(2)->setTime(18, 0), 'venue' => 'Main hall',
        'leaving_from' => 2019, 'leaving_to' => 2021,
    ], $extra));
    Tenant::clear();

    return $event;
}

it('invites only consented alumni with an email, inside the leaving years', function () {
    $event = eventFor();
    Tenant::set($this->school);
    expect(App\Services\AlumniEvents::audience($event)->pluck('name')->all())->toBe(['Leila Naser']);
    Tenant::clear();
});

it('limits the audience to a tag when one is set', function () {
    $event = eventFor(['leaving_from' => null, 'leaving_to' => null, 'tag_id' => $this->tag->id]);
    Tenant::set($this->school);
    expect(App\Services\AlumniEvents::audience($event)->pluck('name')->all())->toBe(['Leila Naser']);
    Tenant::clear();
});

it('sends each invitation once, even when invitations are sent again', function () {
    $event = eventFor();
    $this->actingAs($this->admin)->withSession($this->session)->post('/alumni/events/'.$event->id.'/invite')->assertRedirect();
    $this->actingAs($this->admin)->withSession($this->session)->post('/alumni/events/'.$event->id.'/invite')->assertRedirect();

    Tenant::set($this->school);
    expect(AlumniEventInvite::count())->toBe(1)
        ->and(Message::where('channel', 'email')->where('to_address', 'leila@example.test')->count())->toBe(1);
    Tenant::clear();
});

it('records the reply, the guests, and the check-in on the day', function () {
    $event = eventFor();
    $this->actingAs($this->admin)->withSession($this->session)->post('/alumni/events/'.$event->id.'/invite');

    Tenant::set($this->school);
    $invite = AlumniEventInvite::firstOrFail();
    $token = $invite->token;
    Tenant::clear();

    $this->get($this->base.'/alumni/rsvp/'.$token)->assertOk();
    $this->post($this->base.'/alumni/rsvp/'.$token, ['answer' => 'yes', 'guests' => 2])->assertRedirect();

    Tenant::set($this->school);
    $invite->refresh();
    expect($invite->opened_at)->not->toBeNull()
        ->and($invite->registered_at)->not->toBeNull()
        ->and($invite->guests)->toBe(2)
        ->and($invite->status())->toBe('Registered');
    Tenant::clear();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/alumni/events/'.$event->id.'/check-in/'.$invite->id)->assertRedirect();

    Tenant::set($this->school);
    expect($invite->fresh()->attended_at)->not->toBeNull();
    Tenant::clear();
});

it('closes the reply link after the reply-by date', function () {
    $event = eventFor(['rsvp_by' => now()->subDay()->toDateString()]);
    Tenant::set($this->school);
    $invite = AlumniEventInvite::create(['school_id' => $this->school->id, 'alumni_event_id' => $event->id, 'alumnus_id' => $this->inside->id, 'token' => 'expired-token-123', 'invited_at' => now()]);
    Tenant::clear();

    $this->post($this->base.'/alumni/rsvp/'.$invite->token, ['answer' => 'yes'])->assertStatus(422);
});

it('only lets staff with alumni.events create events', function () {
    $this->actingAs($this->finance)->withSession($this->session)
        ->post('/alumni/events', ['title' => 'Nope', 'starts_at' => '2027-03-01T18:00'])
        ->assertForbidden();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/alumni/events', ['title' => 'Reunion', 'starts_at' => '2027-03-01T18:00', 'leaving_from' => 2022, 'leaving_to' => 2019])
        ->assertSessionHasErrors('leaving_to');
});
