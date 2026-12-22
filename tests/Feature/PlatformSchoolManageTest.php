<?php

use App\Models\EducationGroup;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\User;

beforeEach(function () {
    $this->super = User::create(['name' => 'Operator', 'email' => 'mg@standardtouch.test', 'password' => 'x', 'is_super_admin' => true]);
});

it('filters the list and returns counts, plan and health', function () {
    $a = makeSchool('mg-a');
    $b = makeSchool('mg-b');
    $c = makeSchool('mg-c');
    $other = EducationGroup::create(['name' => 'Elsewhere', 'is_demo' => false]);
    $b->update(['suspended_at' => now()]);
    $c->update(['education_group_id' => $other->id]);
    $a->update(['plan_id' => Plan::firstOrCreate(['name' => 'Starter'])->id]);

    $this->actingAs($this->super)->get('/platform/schools?status=suspended')
        ->assertInertia(fn ($p) => $p->has('schools', 1)->where('counts.total', 3)->where('counts.suspended', 1));
    $this->get("/platform/schools?group_id={$other->id}")->assertInertia(fn ($p) => $p->has('schools', 1));
    $this->get('/platform/schools?q=mg-a')->assertInertia(fn ($p) => $p->has('schools', 1)
        ->where('schools.0.plan', 'Starter')->where('schools.0.health', fn ($h) => in_array($h, ['ok', 'watch', 'attention'])));
});

it('shows health, usage and admins, and audits an edit', function () {
    $school = makeSchool('mg-show');
    $admin = staffIn($school, 'School administrator');

    $this->actingAs($this->super)->get("/platform/schools/{$school->id}")->assertInertia(fn ($p) => $p->component('Platform/SchoolShow')
        ->has('health.status')->where('usage.seats.used', 1)->where('admins.0.email', $admin->email));
    $this->patch("/platform/schools/{$school->id}", ['name' => 'New name', 'city' => 'Sharjah', 'education_group_id' => $school->education_group_id])->assertSessionHasNoErrors();
    $log = PlatformAuditLog::where('action', 'school.update')->sole();
    expect($log->details['from']['name'])->toBe('Mg-show School')->and($log->details['to']['city'])->toBe('Sharjah');
});

it('keeps live schools out of demo groups and needs the exact name to mark demo', function () {
    $school = makeSchool('mg-demo');
    $live = EducationGroup::create(['name' => 'Live', 'is_demo' => false]);
    $demoGroup = $school->educationGroup;
    $school->update(['education_group_id' => $live->id, 'is_demo' => false]);
    $url = "/platform/schools/{$school->id}";

    $this->actingAs($this->super)->patch($url, ['name' => $school->name, 'city' => 'Dubai', 'education_group_id' => $demoGroup->id])->assertSessionHasErrors('education_group_id');
    $this->post("$url/demo-flag", ['is_demo' => true, 'confirm_name' => 'nope'])->assertSessionHasErrors('confirm_name');
    $this->post("$url/demo-flag", ['is_demo' => true, 'confirm_name' => $school->name])->assertSessionHasNoErrors();
    expect($school->fresh()->is_demo)->toBeTrue()->and(PlatformAuditLog::where('action', 'school.demo_on')->exists())->toBeTrue();
});

it('is for the super admin only and 404s on an unknown school', function () {
    $school = makeSchool('mg-403');
    $admin = staffIn($school, 'School administrator');
    $url = "/platform/schools/{$school->id}";

    $this->actingAs($admin)->get($url)->assertForbidden();
    $this->patch($url)->assertForbidden();
    foreach (['suspend', 'reactivate', 'demo-flag'] as $action) {
        $this->post("$url/$action")->assertForbidden();
    }
    $this->actingAs($this->super)->get('/platform/schools/999999')->assertNotFound();
});
