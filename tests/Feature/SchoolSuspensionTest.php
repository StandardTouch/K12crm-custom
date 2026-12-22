<?php

use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Support\Tenant;

function suspendNow($school): void
{
    $school->update(['suspended_at' => now(), 'suspended_reason' => 'Unpaid']);
}

function suOperator(): User
{
    return User::create(['name' => 'Operator', 'email' => 'su@standardtouch.test', 'password' => 'x', 'is_super_admin' => true]);
}

it('writes history on suspend and reactivate', function () {
    $school = makeSchool('su-h');
    $url = "/platform/schools/{$school->id}";

    $this->actingAs(suOperator())->post("$url/suspend", ['reason' => 'Left the service'])->assertSessionHasNoErrors();
    $log = PlatformAuditLog::where('action', 'school.suspend')->sole();
    expect($log->details)->toEqual(['from' => 'active', 'to' => 'suspended', 'reason' => 'Left the service'])
        ->and($school->fresh()->suspended_at)->not->toBeNull();

    $this->post("$url/reactivate");
    expect($school->fresh()->suspended_at)->toBeNull()->and(PlatformAuditLog::where('action', 'school.reactivate')->exists())->toBeTrue();
});

it('signs out staff, and signs them in again after reactivation', function () {
    $school = makeSchool('su-s');
    $staff = staffIn($school, 'School administrator');
    suspendNow($school);

    $this->actingAs($staff)->get('/')->assertRedirect('/login')->assertSessionHas('error', __('platform.schoolSuspendedNotice'));
    $this->assertGuest('web');

    $school->update(['suspended_at' => null]);
    Tenant::clear();
    $this->actingAs($staff)->get('/')->assertOk();
});

it('lands staff in their other school and hides the suspended one', function () {
    $a = makeSchool('su-a');
    $b = makeSchool('su-b');
    $staff = staffIn($a, 'School administrator');
    $staff->schools()->attach($b->id);
    suspendNow($a);

    $this->actingAs($staff)->withSession(['school_id' => $a->id])->get('/')->assertOk()
        ->assertInertia(fn ($p) => $p->where('school.id', $b->id)->has('schools', 1));
    $this->post("/switch-school/{$a->id}")->assertNotFound();
    $this->get('/s/su-a/')->assertNotFound();
});

it('signs out parents, ignores the school at parent login and hides public pages', function () {
    $school = makeSchool('su-p');
    [, $guardian] = familyIn($school);
    suspendNow($school);

    $this->actingAs($guardian, 'parent')->get('/parent')->assertRedirect('/parent/login');
    $this->assertGuest('parent');
    Tenant::clear();
    $this->post('/parent/login', ['email' => $guardian->email, 'password' => 'secret'])->assertSessionHasErrors('email');
    $this->get('/s/su-p/apply')->assertNotFound();
});

it('still lets the super admin enter', function () {
    $school = makeSchool('su-e');
    suspendNow($school);

    $this->actingAs(suOperator())->post("/platform/schools/{$school->id}/enter", ['reason' => 'checking the account']);
    $this->get('/')->assertOk();
});
