<?php

use App\Models\Message;
use App\Services\Messaging;
use App\Support\Tenant;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->school = makeSchool('inbox');
    $this->user = staffIn($this->school, 'School administrator');
    $this->lead = inquiryIn($this->school, ['phone' => '+966500000010']);
    $this->session = ['school_id' => $this->school->id];
    inSchool($this->school, function () {
        Messaging::receive('whatsapp', $this->lead, '+966500000010', 'one');
        Messaging::receive('whatsapp', $this->lead, '+966500000010', 'two');
        Messaging::receive('whatsapp', null, '+966500000099', 'three');
    });
});

it('groups by conversation and replies into the lead', function () {
    $key = 'inquiry:'.$this->lead->id;
    $this->actingAs($this->user)->withSession($this->session)->get('/inbox?conversation='.$key)
        ->assertInertia(fn (AssertableInertia $p) => $p->has('conversations.data', 2)->has('thread.messages', 2));
    $this->actingAs($this->user)->withSession($this->session)->get('/inbox?filter=unlinked')
        ->assertInertia(fn (AssertableInertia $p) => $p->has('conversations.data', 1));

    $this->actingAs($this->user)->withSession($this->session)
        ->post('/inbox/send', ['channel' => 'whatsapp', 'conversation' => $key, 'body' => 'reply'])->assertSessionHasNoErrors();
    Tenant::set($this->school);
    expect(Message::where('body', 'reply')->first()->subject_id)->toBe($this->lead->id);
});

it('gives 404 for another school conversation', function () {
    $other = makeSchool('inboxother');
    $foreign = inquiryIn($other);
    inSchool($other, fn () => Messaging::receive('whatsapp', $foreign, '+966500000011', 'x'));
    $key = 'inquiry:'.$foreign->id;

    $this->actingAs($this->user)->withSession($this->session)->get('/inbox?conversation='.$key)->assertNotFound();
    $this->actingAs($this->user)->withSession($this->session)
        ->post('/inbox/send', ['channel' => 'whatsapp', 'conversation' => $key, 'body' => 'x'])->assertNotFound();
});
