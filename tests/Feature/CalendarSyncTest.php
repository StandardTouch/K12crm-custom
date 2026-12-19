<?php

use App\Models\Appointment;
use App\Models\CalendarBusyBlock;
use App\Models\CalendarConnection;
use App\Models\CalendarEventLink;
use App\Models\Campus;
use App\Models\IntegrationSetting;
use App\Support\Tenant;
use Illuminate\Support\Facades\Http;

/** A fake Google Calendar. $items is what the calendar lists on a catch-up read. */
function fakeGoogleCalendar(array $items = []): void
{
    // The latest list is read from a holder, because Laravel keeps the first matching fake.
    $GLOBALS['gcal_items'] = $items;
    Http::fake(function ($request) {
        $url = $request->url();
        $method = $request->method();
        if (str_contains($url, 'oauth2.googleapis.com/token')) {
            return Http::response(['access_token' => 'at-1', 'refresh_token' => 'rt-1', 'expires_in' => 3600]);
        }
        if (str_contains($url, 'openidconnect.googleapis.com')) {
            return Http::response(['email' => 'officer@calsync.test']);
        }
        if (str_contains($url, '/events/watch')) {
            return Http::response(['id' => 'chan-new', 'resourceId' => 'res-1']);
        }
        if (str_contains($url, '/calendar/v3/calendars/primary/events') && $method === 'GET') {
            return Http::response(['items' => $GLOBALS['gcal_items']]);
        }
        if ($method === 'POST') {
            return Http::response(['id' => 'ext-'.substr(md5($url.microtime()), 0, 8)]);
        }
        if ($method === 'PATCH') {
            return Http::response(['id' => 'patched']);
        }
        if ($method === 'DELETE') {
            return Http::response('', 204);
        }

        return Http::response([], 404);
    });
}

beforeEach(function () {
    $this->school = makeSchool('calsync');
    $this->admin = staffIn($this->school, 'School administrator', 'admin@calsync.test');
    $this->officer = staffIn($this->school, 'Admissions officer', 'officer@calsync.test');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    IntegrationSetting::create(['service' => 'calendar', 'driver' => 'oauth', 'config' => [
        'google_client_id' => 'g-client', 'google_client_secret' => 'g-secret',
        'microsoft_client_id' => '', 'microsoft_client_secret' => '', 'microsoft_tenant' => 'common', 'webhook_secret' => 'hook-secret',
    ]]);
    $this->campus = Campus::first();
    $this->connection = CalendarConnection::create([
        'user_id' => $this->officer->id, 'provider' => 'google', 'calendar_id' => 'primary', 'status' => 'Connected',
        'access_token' => 'at-1', 'refresh_token' => 'rt-1', 'expires_at' => now()->addHour(),
        'subscription_id' => 'chan-1', 'subscription_expires_at' => now()->addDays(5),
    ]);
    Tenant::clear();
});

function tourFor(array $extra = []): Appointment
{
    Tenant::set(test()->school);
    $appt = Appointment::create(array_merge([
        'type' => 'tour', 'campus_id' => test()->campus->id, 'title' => 'Family tour',
        'starts_at' => now()->addDays(3)->setTime(9, 0), 'ends_at' => now()->addDays(3)->setTime(9, 30),
        'assignee_id' => test()->officer->id, 'status' => 'Booked',
    ], $extra));
    Tenant::clear();

    return $appt;
}

it('sends the staff member to the provider sign-in with a state value, or says it is not set up', function () {
    $this->actingAs($this->officer)->withSession($this->session)
        ->get('/calendar/connect/google')
        ->assertRedirect()
        ->assertRedirectContains('accounts.google.com')
        ->assertRedirectContains('calendar.events');

    Tenant::set($this->school);
    IntegrationSetting::where('service', 'calendar')->first()->update(['config' => ['google_client_id' => '', 'google_client_secret' => '', 'webhook_secret' => 'x']]);
    Tenant::clear();

    $this->actingAs($this->officer)->withSession($this->session)
        ->get('/calendar/connect/google')
        ->assertRedirect('/calendar/connections')
        ->assertSessionHasErrors('calendar');
});

it('refuses a callback without the matching state, and stores encrypted tokens when it matches', function () {
    fakeGoogleCalendar();
    $this->actingAs($this->officer)->withSession($this->session)
        ->get('/calendar/callback/google?state=wrong&code=abc')->assertForbidden();

    $oauth = ['provider' => 'google', 'state' => 'st-123', 'user' => $this->officer->id];
    $this->actingAs($this->officer)->withSession($this->session + ['calendar_oauth' => $oauth])
        ->get('/calendar/callback/google?state=st-123&code=abc')
        ->assertRedirect('/calendar/connections');

    Tenant::set($this->school);
    $conn = CalendarConnection::where('user_id', $this->officer->id)->firstOrFail();
    expect($conn->account_email)->toBe('officer@calsync.test')
        ->and($conn->status)->toBe('Connected')
        ->and($conn->access_token)->toBe('at-1');
    $raw = \Illuminate\Support\Facades\DB::table('calendar_connections')->where('id', $conn->id)->value('access_token');
    expect($raw)->not->toBe('at-1');
    Tenant::clear();
});

it('pushes a tour to the assignee calendar, updates it, and removes it when cancelled', function () {
    fakeGoogleCalendar();
    $appt = tourFor();
    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_contains($r->url(), '/calendars/primary/events'));

    Tenant::set($this->school);
    expect(CalendarEventLink::where('appointment_id', $appt->id)->count())->toBe(1);
    Tenant::clear();

    $appt->update(['title' => 'Family tour (moved)']);
    Http::assertSent(fn ($r) => $r->method() === 'PATCH' && str_contains($r->url(), '/events/'));

    $appt->update(['status' => 'Cancelled']);
    Http::assertSent(fn ($r) => $r->method() === 'DELETE');
    Tenant::set($this->school);
    expect(CalendarEventLink::where('appointment_id', $appt->id)->count())->toBe(0);
    Tenant::clear();
});

it('pushes assessments and open days too, but nothing for someone without a connection', function () {
    fakeGoogleCalendar();
    tourFor(['type' => 'open_day']);
    tourFor(['type' => 'assessment']);
    Http::assertSentCount(2);

    Http::fake();
    tourFor(['assignee_id' => $this->admin->id]);
    Http::assertNothingSent();
});

it('cancels a booking when its event is deleted in the calendar, and moves it when the event moves', function () {
    fakeGoogleCalendar();
    $appt = tourFor();
    Tenant::set($this->school);
    $link = CalendarEventLink::where('appointment_id', $appt->id)->firstOrFail();
    $link->update(['external_id' => 'ext-linked']);
    Tenant::clear();

    fakeGoogleCalendar([
        ['id' => 'ext-linked', 'status' => 'cancelled'],
    ]);
    \Artisan::call('calendar:sync');
    expect($appt->fresh()->status)->toBe('Cancelled');

    fakeGoogleCalendar();
    $moved = tourFor();
    Tenant::set($this->school);
    CalendarEventLink::where('appointment_id', $moved->id)->update(['external_id' => 'ext-moved']);
    Tenant::clear();
    fakeGoogleCalendar([
        ['id' => 'ext-moved', 'status' => 'confirmed', 'start' => ['dateTime' => now()->addDays(4)->setTime(14, 0)->toIso8601String()], 'end' => ['dateTime' => now()->addDays(4)->setTime(14, 30)->toIso8601String()]],
    ]);
    \Artisan::call('calendar:sync');
    expect($moved->fresh()->starts_at->format('H:i'))->toBe('14:00')
        ->and($moved->fresh()->status)->toBe('Booked');
});

it('turns other busy events into busy blocks that stop a booking at the same time', function () {
    fakeGoogleCalendar([
        ['id' => 'dentist', 'status' => 'confirmed', 'start' => ['dateTime' => now()->addDays(5)->setTime(10, 0)->toIso8601String()], 'end' => ['dateTime' => now()->addDays(5)->setTime(11, 0)->toIso8601String()]],
        ['id' => 'lunch', 'status' => 'confirmed', 'transparency' => 'transparent', 'start' => ['dateTime' => now()->addDays(5)->setTime(12, 0)->toIso8601String()], 'end' => ['dateTime' => now()->addDays(5)->setTime(13, 0)->toIso8601String()]],
    ]);
    \Artisan::call('calendar:sync');

    Tenant::set($this->school);
    expect(CalendarBusyBlock::count())->toBe(1);
    Tenant::clear();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/calendar', [
            'type' => 'tour', 'campus_id' => $this->campus->id, 'starts_at' => now()->addDays(5)->setTime(10, 30)->format('Y-m-d H:i'),
            'duration_minutes' => 30, 'assignee_id' => $this->officer->id,
        ])
        ->assertSessionHasErrors('starts_at');

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/calendar', [
            'type' => 'tour', 'campus_id' => $this->campus->id, 'starts_at' => now()->addDays(5)->setTime(12, 30)->format('Y-m-d H:i'),
            'duration_minutes' => 30, 'assignee_id' => $this->officer->id,
        ])
        ->assertSessionHasNoErrors();
});

it('accepts a push notification only with the school secret, then syncs that calendar', function () {
    fakeGoogleCalendar();

    $this->postJson('/s/calsync/hooks/google-calendar', [], ['X-Goog-Channel-ID' => 'chan-1', 'X-Goog-Channel-Token' => 'wrong', 'X-Goog-Resource-State' => 'exists'])
        ->assertForbidden();
    Http::assertNotSent(fn ($r) => $r->method() === 'GET');

    $this->postJson('/s/calsync/hooks/google-calendar', [], ['X-Goog-Channel-ID' => 'chan-1', 'X-Goog-Channel-Token' => 'hook-secret', 'X-Goog-Resource-State' => 'exists'])
        ->assertOk();
    Http::assertSent(fn ($r) => $r->method() === 'GET' && str_contains($r->url(), '/calendars/primary/events'));
});

it('answers the Microsoft validation handshake', function () {
    $this->post('/s/calsync/hooks/microsoft-calendar?validationToken=abc123')->assertOk()->assertSee('abc123');
});

it('lets only staff with calendar.sync connect, and only admins change the keys', function () {
    $this->actingAs($this->officer)->withSession($this->session)
        ->post('/calendar/connections/settings', ['google_client_id' => 'hacked'])
        ->assertForbidden();

    $this->actingAs($this->officer)->withSession($this->session)
        ->post('/calendar/connections/google/disconnect')
        ->assertRedirect();

    Tenant::set($this->school);
    expect(CalendarConnection::where('user_id', $this->officer->id)->count())->toBe(0);
    Tenant::clear();
});
