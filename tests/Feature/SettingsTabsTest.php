<?php

beforeEach(function () {
    $this->school = makeSchool('alpha');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->as = fn ($user) => $this->actingAs($user)->withSession(['school_id' => $this->school->id]);
    $this->tabs = [
        '/settings' => 'Settings/General', '/settings/setup' => 'Settings/Setup', '/settings/knowledge' => 'Settings/Knowledge',
        '/settings/ai' => 'Settings/Ai', '/settings/playbooks' => 'Settings/Playbooks', '/settings/custom-fields' => 'Settings/CustomFields',
    ];
});

it('renders each tab for a school administrator', function () {
    foreach ($this->tabs as $url => $component) {
        ($this->as)($this->admin)->get($url)->assertOk()->assertInertia(fn ($page) => $page->component($component));
    }
    ($this->as)($this->admin)->get('/s/alpha/settings/ai')->assertOk();
});

it('refuses an admissions officer on every tab', function () {
    $officer = staffIn($this->school, 'Admissions officer');
    foreach (array_keys($this->tabs) as $url) {
        ($this->as)($officer)->get($url)->assertForbidden();
    }
});

it('redirects /setup and follows ?step only for known steps', function () {
    ($this->as)($this->admin)->get('/setup')->assertRedirect('/settings/setup');
    ($this->as)($this->admin)->get('/settings/setup?step=grades')->assertInertia(fn ($page) => $page->where('startStep', 'grades'));
    ($this->as)($this->admin)->get('/settings/setup?step=nope')->assertInertia(fn ($page) => $page->where('startStep', 'profile'));
});

it('sends only connection state for Hermes and no longer takes its settings', function () {
    ($this->as)($this->admin)->get('/settings/ai')->assertInertia(fn ($page) => $page->where('hermes', ['connected' => false, 'status' => null]));
    expect(($this->as)($this->admin)->post('/settings/hermes', [])->status())->toBeIn([404, 405]);
});
