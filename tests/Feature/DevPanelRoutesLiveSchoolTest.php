<?php

use App\Models\Inquiry;
use App\Models\Message;
use App\Models\User;
use App\Support\Tenant;

// Dev panel simulate routes and the inbox tick only work in demo schools.

it('answers 404 to the dev simulate routes on a live school and creates no inquiry', function () {
    $live = makeLiveSchool('live-dev');
    $user = staffIn($live, 'Admissions officer', 'dev-live@live-dev.test');

    $this->actingAs($user)->withSession(['school_id' => $live->id])
        ->post('/dev/lead', ['source' => 'meta', 'campaign' => 'x'])->assertNotFound();
    $this->actingAs($user)->withSession(['school_id' => $live->id])
        ->post('/dev/whatsapp', ['from' => '0501112222', 'body' => 'hi'])->assertNotFound();
    $this->actingAs($user)->withSession(['school_id' => $live->id])
        ->post('/s/live-dev/dev/lead', ['source' => 'meta', 'campaign' => 'x'])->assertNotFound();

    expect(Inquiry::withoutGlobalScopes()->where('school_id', $live->id)->count())->toBe(0);
});

it('works in a demo school', function () {
    $demo = makeSchool('demo-dev');
    $user = staffIn($demo, 'Admissions officer', 'dev-demo@demo-dev.test');

    $this->actingAs($user)->withSession(['school_id' => $demo->id])
        ->post('/dev/lead', ['source' => 'meta', 'campaign' => 'x'])
        ->assertRedirect();

    expect(Inquiry::withoutGlobalScopes()->where('school_id', $demo->id)->count())->toBe(1);
});

it('answers 404 to the inbox tick on a live school and leaves the status alone', function () {
    $live = makeLiveSchool('live-tick');
    $user = staffIn($live, 'Admissions officer', 'tick-live@live-tick.test');
    Tenant::set($live);
    $message = Message::create(['channel' => 'whatsapp', 'direction' => 'out', 'to_address' => '0500000001', 'body' => 'Hello', 'status' => 'Sent']);
    Tenant::clear();

    $this->actingAs($user)->withSession(['school_id' => $live->id])
        ->post('/inbox/messages/'.$message->id.'/tick')->assertNotFound();

    Tenant::set($live);
    expect($message->fresh()->status)->toBe('Sent');
    Tenant::clear();
});

it('advances Sent to Delivered in a demo school', function () {
    $demo = makeSchool('demo-tick');
    $user = staffIn($demo, 'Admissions officer', 'tick-demo@demo-tick.test');
    Tenant::set($demo);
    $message = Message::create(['channel' => 'whatsapp', 'direction' => 'out', 'to_address' => '0500000002', 'body' => 'Hello', 'status' => 'Sent']);
    Tenant::clear();

    $this->actingAs($user)->withSession(['school_id' => $demo->id])
        ->post('/inbox/messages/'.$message->id.'/tick')->assertRedirect();

    Tenant::set($demo);
    expect($message->fresh()->status)->toBe('Delivered');
    Tenant::clear();
});

it('answers 404 to a tick on another school\'s message', function () {
    $a = makeSchool('demo-tick-a');
    $b = makeSchool('demo-tick-b');
    $user = staffIn($a, 'Admissions officer', 'tick-cross@demo-tick-a.test');
    Tenant::set($b);
    $message = Message::create(['channel' => 'whatsapp', 'direction' => 'out', 'to_address' => '0500000003', 'body' => 'Hello', 'status' => 'Sent']);
    Tenant::clear();

    $this->actingAs($user)->withSession(['school_id' => $a->id])
        ->post('/inbox/messages/'.$message->id.'/tick')->assertNotFound();

    Tenant::set($b);
    expect($message->fresh()->status)->toBe('Sent');
    Tenant::clear();
});
