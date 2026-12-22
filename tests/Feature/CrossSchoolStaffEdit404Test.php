<?php

use App\Models\User;
use App\Services\StaffInvites;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Notification::fake();
    $this->alpha = makeSchool('alpha');
    $this->bravo = makeSchool('bravo');
    $this->admin = staffIn($this->alpha, 'School administrator');
    $this->other = staffIn($this->bravo, 'School administrator');
    $this->super = User::create(['name' => 'Root', 'email' => 'root@platform.test', 'password' => Str::random(20), 'is_super_admin' => true]);
    $this->super->allSchools()->attach($this->alpha->id);
    $role = Role::where('school_id', $this->bravo->id)->where('name', 'Admissions officer')->value('id');
    $this->bravoInvite = StaffInvites::invite($this->bravo, 'soon@bravo.test', null, [$role], [], $this->other)['invitation'];
    $this->actingAs($this->admin)->withSession(['school_id' => $this->alpha->id]);
});

it('gives 404 for another school\'s staff and for super admins', function (string $action) {
    $body = ['role_ids' => [Role::where('school_id', $this->alpha->id)->where('name', 'Admissions officer')->value('id')]];

    $this->post("/settings/staff/{$this->other->id}{$action}", $body)->assertNotFound();
    $this->post("/settings/staff/{$this->super->id}{$action}", $body)->assertNotFound();
})->with(['', '/deactivate', '/reactivate', '/password-reset']);

it('gives 404 for another school\'s invite', function (string $action) {
    $this->post("/settings/staff/invites/{$this->bravoInvite->id}/{$action}")->assertNotFound();
})->with(['resend', 'revoke']);

it('lists only this school\'s staff and invites', function () {
    $this->get('/settings/staff')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Settings/Staff', false)
        ->has('staff', 1)
        ->where('staff.0.email', $this->admin->email)
        ->has('invites', 0));
});
