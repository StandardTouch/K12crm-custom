<?php

use App\Models\StatusChange;
use App\Models\Ticket;
use App\Services\Tickets;

beforeEach(function () {
    $this->a = makeSchool('tkt-assign-a');
    $this->b = makeSchool('tkt-assign-b');
    $this->support = staffIn($this->a, 'Support agent', 'support@tkt-assign-a.test');
    $this->support->update(['name' => 'Alpha Support']);
    $this->officer = staffIn($this->a, 'Admissions officer', 'officer@tkt-assign-a.test');
    $this->bSupport = staffIn($this->b, 'Support agent', 'support@tkt-assign-b.test');
    $this->bSupport->update(['name' => 'Bravo Staff']);
    $this->session = ['school_id' => $this->a->id];

    [, $this->guardian] = familyIn($this->a, 'Tkt');
    $this->ticket = inSchool($this->a, fn () => Tickets::open(['subject' => 'Fee', 'body' => 'Question'], 'portal', null));
    $this->bTicket = inSchool($this->b, fn () => Tickets::open(['subject' => 'Bus', 'body' => 'Late'], 'portal', null));
});

it('assign refuses a user from another school', function () {
    $this->actingAs($this->support)->withSession($this->session)
        ->post('/support/'.$this->ticket->id.'/assign', ['assignee_id' => $this->bSupport->id])
        ->assertSessionHasErrors('assignee_id');

    expect(inSchool($this->a, fn () => Ticket::find($this->ticket->id)->assignee_id))->toBeNull();
});

it('assign accepts a support agent of this school and logs it', function () {
    $this->actingAs($this->support)->withSession($this->session)
        ->post('/support/'.$this->ticket->id.'/assign', ['assignee_id' => $this->support->id])
        ->assertSessionHasNoErrors();

    expect(inSchool($this->a, fn () => Ticket::find($this->ticket->id)->assignee_id))->toBe($this->support->id);
    expect(inSchool($this->a, fn () => \App\Models\Activity::where('subject_id', $this->ticket->id)->where('body', 'like', '%Assigned to Alpha Support%')->exists()))->toBeTrue();
});

it('an officer without tickets.assign gets 403', function () {
    $this->actingAs($this->officer)->withSession($this->session)
        ->post('/support/'.$this->ticket->id.'/assign', ['assignee_id' => $this->support->id])
        ->assertForbidden();
});

it('lists only this school ticket staff as assignees', function () {
    $response = $this->actingAs($this->support)->withSession($this->session)->get('/support/'.$this->ticket->id);

    $response->assertOk();
    $names = collect($response->viewData('page')['props']['assignees'])->pluck('name')->all();

    expect($names)->toContain('Alpha Support')
        ->and($names)->not->toContain('Bravo Staff');
});

it('a ticket from school B is 404 for school A staff', function () {
    $this->actingAs($this->support)->withSession($this->session)
        ->get('/support/'.$this->bTicket->id)
        ->assertNotFound();
});

it('open, staff reply, parent reply and resolve write from, to and actor rows', function () {
    $ticket = inSchool($this->a, fn () => Tickets::open(['subject' => 'Uniform', 'body' => 'Sizes?'], 'portal', null));

    inSchool($this->a, function () use ($ticket) {
        Tickets::staffReply($ticket->fresh(), 'Sizes are on the website.', $this->support->id);
        Tickets::parentReply($ticket->fresh(), 'Thank you.', $this->guardian->id);
        Tickets::resolve($ticket->fresh(), $this->support->id);
    });

    $rows = inSchool($this->a, fn () => StatusChange::where('subject_type', $ticket->getMorphClass())->where('subject_id', $ticket->id)
        ->orderBy('id')->get(['from_status', 'to_status', 'actor_type', 'actor_id'])->map->toArray()->all());

    expect($rows)->toBe([
        ['from_status' => null, 'to_status' => 'Open', 'actor_type' => 'parent', 'actor_id' => null],
        ['from_status' => 'Open', 'to_status' => 'Waiting on parent', 'actor_type' => 'staff', 'actor_id' => $this->support->id],
        ['from_status' => 'Waiting on parent', 'to_status' => 'Open', 'actor_type' => 'parent', 'actor_id' => $this->guardian->id],
        ['from_status' => 'Open', 'to_status' => 'Resolved', 'actor_type' => 'staff', 'actor_id' => $this->support->id],
    ]);
});
