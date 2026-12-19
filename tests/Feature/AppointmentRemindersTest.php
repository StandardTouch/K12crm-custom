<?php

use App\Models\Appointment;
use App\Models\Application;
use App\Models\Campus;
use App\Models\Family;
use App\Models\Grade;
use App\Models\Message;
use App\Services\AppointmentReminders;
use App\Support\Tenant;
use Carbon\Carbon;

beforeEach(function () {
    $this->school = makeSchool('visits');
    $this->session = ['school_id' => $this->school->id];
    Tenant::set($this->school);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    [$this->family, , $this->student] = familyIn($this->school, 'Visit');
    $this->family->update(['primary_phone' => '+971501112233', 'primary_email' => 'visit@example.test']);
    $this->application = Application::create([
        'ref_no' => 'APP-V-1', 'student_id' => $this->student->id, 'family_id' => $this->family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'School Visit Booked',
    ]);
    // WhatsApp is only used for a template once Meta has approved it.
    \App\Services\MessageTemplates::ensureDefaults();
    \App\Models\MessageTemplate::where('key', 'appointment.reminder')->update(['wa_status' => 'Approved']);
    Tenant::clear();
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(null);
    $this->now = Carbon::parse('2027-01-10 09:00:00', 'UTC');
});

it('falls back to SMS while the WhatsApp template is not approved', function () {
    inSchool($this->school, fn () => \App\Models\MessageTemplate::where('key', 'appointment.reminder')->update(['wa_status' => 'Pending']));
    bookVisit($this, $this->now->copy()->addHours(24)->addMinutes(5));
    inSchool($this->school, fn () => AppointmentReminders::run($this->now));
    expect(Message::withoutGlobalScopes()->where('idempotency_key', 'like', 'appt:%:24h:%')->value('channel'))->toBe('sms');
});

function bookVisit($test, Carbon $startsAt, string $status = 'Booked'): Appointment
{
    return inSchool($test->school, fn () => Appointment::create([
        'campus_id' => Campus::first()->id, 'type' => 'tour', 'subject_type' => (new Application)->getMorphClass(),
        'subject_id' => $test->application->id, 'title' => 'School tour', 'starts_at' => $startsAt,
        'ends_at' => $startsAt->copy()->addHour(), 'capacity' => 1, 'status' => $status,
    ]));
}

it('sends a 24-hour reminder once, even when the run repeats', function () {
    bookVisit($this, $this->now->copy()->addHours(24)->addMinutes(5));

    $first = inSchool($this->school, fn () => AppointmentReminders::run($this->now));
    $second = inSchool($this->school, fn () => AppointmentReminders::run($this->now));

    expect($first)->toBe(1)->and($second)->toBe(0);
    expect(Message::withoutGlobalScopes()->where('idempotency_key', 'like', 'appt:%:24h:%')->count())->toBe(1);
});

it('sends a 2-hour reminder for a visit that is 2 hours away, not a 24-hour one', function () {
    bookVisit($this, $this->now->copy()->addHours(2)->addMinutes(3));

    $sent = inSchool($this->school, fn () => AppointmentReminders::run($this->now));
    expect($sent)->toBe(1);
    expect(Message::withoutGlobalScopes()->where('idempotency_key', 'like', 'appt:%:2h:%')->count())->toBe(1);
});

it('does not remind for a cancelled visit', function () {
    bookVisit($this, $this->now->copy()->addHours(24)->addMinutes(5), 'Cancelled');

    expect(inSchool($this->school, fn () => AppointmentReminders::run($this->now)))->toBe(0);
});

it('uses the family\'s chosen channel, and WhatsApp by default when there is a phone', function () {
    bookVisit($this, $this->now->copy()->addHours(24)->addMinutes(5));
    inSchool($this->school, fn () => AppointmentReminders::run($this->now));
    expect(Message::withoutGlobalScopes()->where('idempotency_key', 'like', 'appt:%:24h:%')->value('channel'))->toBe('whatsapp');

    inSchool($this->school, fn () => $this->family->update(['preferred_channel' => 'email']));
    bookVisit($this, $this->now->copy()->addHours(2)->addMinutes(3));
    inSchool($this->school, fn () => AppointmentReminders::run($this->now));
    expect(Message::withoutGlobalScopes()->where('idempotency_key', 'like', 'appt:%:2h:%')->value('channel'))->toBe('email');
});

it('gives a signed calendar link that works, and refuses an unsigned one', function () {
    bookVisit($this, $this->now->copy()->addHours(2)->addMinutes(3));
    inSchool($this->school, fn () => AppointmentReminders::run($this->now));
    $body = inSchool($this->school, fn () => Message::where('channel', 'whatsapp')->latest('id')->value('body'));
    preg_match('#https?://\S+calendar\.ics\?\S+#', $body, $m);
    $ics = $m[0] ?? null;

    expect($ics)->not->toBeNull();
    $this->get(html_entity_decode($ics))->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
    $this->get(strtok(html_entity_decode($ics), '?'))->assertForbidden();
});
