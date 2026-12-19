<?php

use App\Models\Message;
use App\Models\Ticket;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('tickets-msg');
    $this->support = staffIn($this->school, 'Support agent', 'support@tickets-msg.test');
    $this->reviewer = staffIn($this->school, 'Academic reviewer', 'reviewer@tickets-msg.test');
    [$this->family] = familyIn($this->school, 'Haddad');

    Tenant::set($this->school);
    $this->inbound = Message::create([
        'channel' => 'whatsapp', 'direction' => 'in', 'subject_type' => $this->family->getMorphClass(), 'subject_id' => $this->family->id,
        'to_address' => '0500000001', 'body' => "Can we pay the second term in two parts?\nThanks", 'status' => 'Read',
    ]);
    $this->outbound = Message::create([
        'channel' => 'whatsapp', 'direction' => 'out', 'to_address' => '0500000001', 'body' => 'Hello', 'status' => 'Sent',
    ]);
    Tenant::clear();
});

it('turns an inbound message into a ticket with the message as the first entry', function () {
    $this->actingAs($this->support)->withSession(['school_id' => $this->school->id])
        ->post('/inbox/messages/'.$this->inbound->id.'/ticket')
        ->assertRedirect();

    Tenant::set($this->school);
    $ticket = Ticket::where("source_message_id", $this->inbound->id)->firstOrFail();
    expect($ticket->family_id)->toBe($this->family->id)
        ->and($ticket->channel)->toBe('whatsapp')
        ->and($ticket->status)->toBe('Open')
        ->and($ticket->subject)->toBe('Can we pay the second term in two parts? Thanks')
        ->and($ticket->messages()->count())->toBe(1)
        ->and($ticket->messages()->first()->author_type)->toBe('parent');
    Tenant::clear();
});

it('returns the same ticket when the same message is made into one twice', function () {
    $url = '/inbox/messages/'.$this->inbound->id.'/ticket';
    $this->actingAs($this->support)->withSession(['school_id' => $this->school->id])->post($url)->assertRedirect();
    $this->actingAs($this->support)->withSession(['school_id' => $this->school->id])->post($url)->assertRedirect();

    Tenant::set($this->school);
    expect(Ticket::where('source_message_id', $this->inbound->id)->count())->toBe(1);
    Tenant::clear();
});

it('only makes tickets from incoming messages, and only for staff who can open tickets', function () {
    $this->actingAs($this->support)->withSession(['school_id' => $this->school->id])
        ->post('/inbox/messages/'.$this->outbound->id.'/ticket')
        ->assertStatus(422);

    $this->actingAs($this->reviewer)->withSession(['school_id' => $this->school->id])
        ->post('/inbox/messages/'.$this->inbound->id.'/ticket')
        ->assertForbidden();
});
