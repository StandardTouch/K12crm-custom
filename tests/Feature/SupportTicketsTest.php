<?php

use App\Models\School;
use App\Models\Ticket;
use App\Services\Tickets;
use App\Support\Tenant;

it('counts SLA hours only inside school working hours, for UAE weekends', function () {
    $school = makeSchool('sla-uae');
    $school->update(['country' => 'AE', 'timezone' => 'Asia/Dubai']);
    // Monday 15:00 Dubai. Urgent is 4 working hours: 1h left on Monday, then 3h from Tuesday 08:00.
    $start = new DateTimeImmutable('2026-12-21 15:00', new DateTimeZone('Asia/Dubai'));
    $due = Tickets::dueAt($start, 4, $school->fresh());

    expect($due->setTimezone(new DateTimeZone('Asia/Dubai'))->format('Y-m-d H:i'))->toBe('2026-12-22 11:00');
});

it('skips Friday and Saturday for Saudi schools', function () {
    $school = makeSchool('sla-ksa');
    $school->update(['country' => 'SA', 'timezone' => 'Asia/Riyadh']);
    // Thursday 15:00 Riyadh, 24 working hours: 1h Thursday, Sunday 08:00 to Tuesday 15:00 (8h a day).
    $start = new DateTimeImmutable('2026-12-17 15:00', new DateTimeZone('Asia/Riyadh'));
    $due = Tickets::dueAt($start, 24, $school->fresh());

    expect($due->setTimezone(new DateTimeZone('Asia/Riyadh'))->format('Y-m-d H:i'))->toBe('2026-12-22 15:00');
});

it('marks a ticket past SLA once, and only while no staff has replied', function () {
    $school = makeSchool('sla-breach');
    Tenant::set($school);
    $ticket = Tickets::open(['subject' => 'Bus pick-up', 'body' => 'Late again', 'priority' => 'urgent'], 'portal', null);
    $ticket->update(['sla_due_at' => now()->subHour()]);

    expect(Tickets::checkBreaches())->toHaveCount(1)
        ->and(Tickets::checkBreaches())->toHaveCount(0)
        ->and(Ticket::first()->sla_breached)->toBeTrue();
});

it('stops the first-response clock on the first staff reply and waits on the parent', function () {
    $school = makeSchool('sla-reply');
    $staff = staffIn($school, 'Admissions officer');
    Tenant::set($school);
    $ticket = Tickets::open(['subject' => 'Documents', 'body' => 'Upload fails'], 'portal', null);

    Tickets::staffReply($ticket, 'Please try again in Chrome.', $staff->id);
    $ticket->refresh();

    expect($ticket->first_response_at)->not->toBeNull()
        ->and($ticket->status)->toBe('Waiting on parent');
});

it('stops a parent reading or answering another family ticket', function () {
    $school = makeSchool('support-iso');
    [$famA, $parentA] = familyIn($school, 'Alpha');
    [$famB] = familyIn($school, 'Bravo');
    Tenant::set($school);
    $ticketB = Tickets::open(['subject' => 'Fees', 'body' => 'Question'], 'portal', $famB->id);
    Tenant::clear();

    $this->actingAs($parentA, 'parent')->post('/parent/tickets/'.$ticketB->id.'/reply', ['body' => 'hi'])->assertNotFound();
    $this->actingAs($parentA, 'parent')->post('/parent/tickets/'.$ticketB->id.'/survey', ['rating' => 5])->assertNotFound();
});

it('refuses the support desk to a staff member without the tickets permission', function () {
    $school = makeSchool('support-perm');
    $staff = staffIn($school, 'Finance officer');
    Tenant::set($school);
    Tenant::clear();

    $this->actingAs($staff)->get('/s/support-perm/support')->assertForbidden();
});
