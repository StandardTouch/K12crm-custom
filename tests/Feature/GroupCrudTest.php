<?php

use App\Models\EducationGroup;
use App\Models\PlatformAuditLog;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->super = User::create(['name' => 'Operator', 'email' => 'crud@standardtouch.test', 'password' => 'x', 'is_super_admin' => true]);
});

it('creates a group and audits it', function () {
    $this->actingAs($this->super)->post('/platform/groups', ['name' => 'North'])->assertRedirect();

    expect(EducationGroup::where('name', 'North')->exists())->toBeTrue()
        ->and(PlatformAuditLog::where('action', 'group.create')->exists())->toBeTrue();
});

it('lists groups with school counts and refuses a duplicate name', function () {
    makeSchool('cnt-a');
    makeSchool('cnt-b');

    $this->actingAs($this->super)->get('/platform/groups')
        ->assertInertia(fn ($p) => $p->component('Platform/Groups/Index')->where('groups.0.schools_count', 2));
    $this->post('/platform/groups', ['name' => 'Test group'])->assertSessionHasErrors('name');
});

it('renames a group, locks the demo flag once it has schools, and deletes only empty groups', function () {
    $school = makeSchool('ren-a');
    $full = $school->educationGroup;
    $url = "/platform/groups/{$full->id}";

    $this->actingAs($this->super)->patch($url, ['name' => 'Renamed', 'is_demo' => true])->assertSessionHasNoErrors();
    expect($full->fresh()->name)->toBe('Renamed')->and(PlatformAuditLog::where('action', 'group.update')->exists())->toBeTrue();
    $this->patch($url, ['name' => 'Renamed', 'is_demo' => false])->assertSessionHasErrors('is_demo');
    $this->post("$url/delete")->assertSessionHas('error');
    expect($full->fresh())->not->toBeNull()->and($school->fresh())->not->toBeNull();

    $empty = EducationGroup::create(['name' => 'Empty', 'is_demo' => false]);
    $this->post("/platform/groups/{$empty->id}/delete")->assertRedirect('/platform/groups');
    expect($empty->fresh())->toBeNull();
});

it('creates a school with a new group name', function () {
    Queue::fake();
    Notification::fake();

    $this->actingAs($this->super)->post('/platform/schools', [
        'name' => 'Fresh School', 'new_group_name' => 'Fresh group', 'country_choice' => 'AE', 'city' => 'Dubai',
        'admin_name' => 'A', 'admin_email' => 'a@fresh.test',
    ])->assertRedirect('/platform/schools');

    $school = School::where('name', 'Fresh School')->sole();
    expect($school->educationGroup->name)->toBe('Fresh group')->and($school->is_demo)->toBeFalse();
});

it('gives 403 on group routes to anyone else, and 404 for an unknown group', function () {
    $school = makeSchool('g403');
    $admin = staffIn($school, 'School administrator');
    $id = $school->education_group_id;

    $this->actingAs($admin)->get('/platform/groups')->assertForbidden();
    $this->post('/platform/groups', ['name' => 'x'])->assertForbidden();
    $this->get("/platform/groups/$id")->assertForbidden();
    $this->patch("/platform/groups/$id", ['name' => 'x'])->assertForbidden();
    $this->actingAs($this->super)->get('/platform/groups/999999')->assertNotFound();
});
