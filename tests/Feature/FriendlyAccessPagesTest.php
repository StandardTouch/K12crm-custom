<?php

use Inertia\Testing\AssertableInertia;

// Pages are Vue files, which the Inertia view finder cannot see, so skip that check here.
beforeEach(fn () => config(['inertia.testing.ensure_pages_exist' => false]));

it('shows a no-access page that names the roles, not a bare 403', function () {
    $school = makeSchool('no-access');
    $finance = staffIn($school, 'Finance officer');

    $this->actingAs($finance)->withSession(['school_id' => $school->id])
        ->get('/inquiries')
        ->assertStatus(403)
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Errors/Locked')
            ->where('kind', 'no-access')
            ->where('roles', fn ($roles) => in_array('Admissions officer', $roles->toArray(), true)));
});

it('keeps the JSON 403 for API callers', function () {
    $school = makeSchool('no-access-json');
    $finance = staffIn($school, 'Finance officer');

    $this->actingAs($finance)->withSession(['school_id' => $school->id])
        ->getJson('/inquiries')
        ->assertStatus(403);
});

it('shows an AI-off notice for the manager review page when AI is off', function () {
    $school = makeSchool('ai-off');
    $admin = staffIn($school, 'School administrator');

    $this->actingAs($admin)->withSession(['school_id' => $school->id])
        ->get('/ai/manager-review')
        ->assertStatus(403)
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Errors/Locked')
            ->where('kind', 'feature-off')
            ->where('feature', 'manager_review'));
});

it('shows the not-enabled notice on the placeholder modules without sample rows', function () {
    $school = makeSchool('not-enabled');
    $admin = staffIn($school, 'School administrator');

    $this->actingAs($admin)->withSession(['school_id' => $school->id])
        ->get('/support')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Errors/Locked')
            ->where('kind', 'not-enabled'));
});
