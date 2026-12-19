<?php

use App\Models\SavedReply;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('replies');
    $this->admin = staffIn($this->school, 'School administrator', 'admin@replies.test');
    $this->support = staffIn($this->school, 'Support agent', 'support@replies.test');
    $this->session = ['school_id' => $this->school->id];
    [$this->family] = familyIn($this->school, 'Mansour');
    $this->base = '/s/'.$this->school->slug;
});

it('lets the school administrator share a reply with a merge field that is filled for the family', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/saved-replies', [
            'scope' => 'shared', 'title' => 'Fees question', 'shortcut' => 'fees',
            'body_en' => 'Dear {{family.name}}, the fee office opens at 8.', 'body_ar' => 'عزيزتي {{family.name}}، المكتب يفتح في الثامنة.',
        ])->assertRedirect();

    $this->actingAs($this->support)->withSession($this->session)
        ->getJson('/saved-replies/search?q=fe&family_id='.$this->family->id)
        ->assertOk()
        ->assertJsonPath('items.0.shortcut', 'fees')
        ->assertJsonPath('items.0.body', 'Dear '.$this->family->name.', the fee office opens at 8.');

    $this->actingAs($this->support)->withSession($this->session)
        ->getJson('/saved-replies/search?q=fees&lang=ar&family_id='.$this->family->id)
        ->assertJsonPath('items.0.body', 'عزيزتي '.$this->family->name.'، المكتب يفتح في الثامنة.');
});

it('stops other staff from sharing, and keeps personal replies to their owner', function () {
    $this->actingAs($this->support)->withSession($this->session)
        ->post('/saved-replies', ['scope' => 'shared', 'title' => 'Nope', 'body_en' => 'x'])
        ->assertForbidden();

    $this->actingAs($this->support)->withSession($this->session)
        ->post('/saved-replies', ['scope' => 'personal', 'title' => 'My check-in', 'shortcut' => 'mine', 'body_en' => 'See you at the gate.'])
        ->assertRedirect();

    $this->actingAs($this->support)->withSession($this->session)
        ->getJson('/saved-replies/search?q=mine')->assertJsonPath('items.0.title', 'My check-in');

    $this->actingAs($this->admin)->withSession($this->session)
        ->getJson('/saved-replies/search?q=mine')->assertJsonCount(0, 'items');
});

it('refuses a second shared reply with the same shortcut', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/saved-replies', ['scope' => 'shared', 'title' => 'One', 'shortcut' => 'hours', 'body_en' => 'Open 8 to 4.'])->assertRedirect();
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/saved-replies', ['scope' => 'shared', 'title' => 'Two', 'shortcut' => 'Hours', 'body_en' => 'Other.'])
        ->assertSessionHasErrors('shortcut');

    Tenant::set($this->school);
    expect(SavedReply::where('shortcut', 'hours')->count())->toBe(1);
    Tenant::clear();
});

it('falls back to English when no Arabic text is saved', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/saved-replies', ['scope' => 'shared', 'title' => 'Bus', 'shortcut' => 'bus', 'body_en' => 'The bus leaves at 7.'])
        ->assertRedirect();

    $this->actingAs($this->support)->withSession($this->session)
        ->getJson('/saved-replies/search?q=bus&lang=ar')
        ->assertJsonPath('items.0.body', 'The bus leaves at 7.');
});
