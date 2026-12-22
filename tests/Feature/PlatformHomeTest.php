<?php

use App\Models\User;

beforeEach(function () {
    $this->school = makeSchool('home');
    $this->super = User::factory()->create(['is_super_admin' => true]);
});

it('sends the super admin to the platform dashboard', function () {
    $this->actingAs($this->super)->get('/')->assertRedirect('/platform');
    $this->get('/platform')->assertInertia(fn ($p) => $p->component('Platform/Home')
        ->where('counts.schools', 1)->where('counts.active', 1));
});

it('shows the school dashboard once the super admin enters a school', function () {
    $this->actingAs($this->super)->post("/platform/schools/{$this->school->id}/enter", ['reason' => 'Checking setup'])->assertRedirect('/');
    $this->get('/')->assertOk();
});

it('refuses the platform dashboard to school staff', function () {
    $this->actingAs(staffIn($this->school, 'School administrator'))->get('/platform')->assertForbidden();
});
