<?php

use App\Models\Activity;
use App\Services\Assignment;
use App\Support\Access;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->alpha = makeSchool('alpha');
    $this->admin = staffIn($this->alpha, 'School administrator');
    $this->officer = staffIn($this->alpha, 'Admissions officer');
    $this->custom = inSchool($this->alpha, function () {
        $role = Role::create(['name' => 'Lead desk', 'guard_name' => 'web', 'school_id' => $this->alpha->id]);
        $role->givePermissionTo('inquiries.view', 'inquiries.assign');

        return $role;
    });
    $this->adminRole = Role::where('school_id', $this->alpha->id)->where('name', 'School administrator')->first();
    $this->change = fn ($as, $user, array $ids) => $this->actingAs($as)->withSession(['school_id' => $this->alpha->id])
        ->post("/settings/staff/{$user->id}", ['role_ids' => $ids]);
    $this->roleNames = function ($user) {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->alpha->id);

        return $user->fresh()->getRoleNames()->all();
    };
});

it('gives a custom role to a staff member, who then receives leads, and writes history', function () {
    ($this->change)($this->admin, $this->officer, [$this->custom->id])->assertSessionHasNoErrors();

    expect(($this->roleNames)($this->officer))->toBe(['Lead desk'])
        ->and(Assignment::availableOfficerIds($this->alpha->id)->all())->toContain($this->officer->id);
    $body = inSchool($this->alpha, fn () => Activity::where('type', 'staff')->latest('id')->value('body'));
    expect($body)->toContain('Admissions officer')->toContain('Lead desk');
});

it('refuses changes without users.edit, and to your own roles', function () {
    ($this->change)($this->officer, $this->admin, [$this->custom->id])->assertStatus(403);
    ($this->change)($this->admin, $this->admin, [$this->custom->id])->assertSessionHasErrors('role_ids');
});

it('refuses removing a role you do not fully hold', function () {
    $hr = inSchool($this->alpha, function () {
        $role = Role::create(['name' => 'HR', 'guard_name' => 'web', 'school_id' => $this->alpha->id]);
        $role->givePermissionTo('users.view', 'users.edit', 'inquiries.view', 'inquiries.assign');

        return $role;
    });
    $person = staffIn($this->alpha, 'HR', 'hr@alpha.test');

    ($this->change)($person, $this->admin, [$this->custom->id])->assertSessionHasErrors('role_ids');
    expect(($this->roleNames)($this->admin))->toBe(['School administrator']);
});

it('keeps the last active School administrator', function () {
    inSchool($this->alpha, function () {
        Role::create(['name' => 'Everything', 'guard_name' => 'web', 'school_id' => $this->alpha->id])
            ->givePermissionTo(Access::allPermissions());
    });
    $all = staffIn($this->alpha, 'Everything', 'all@alpha.test');

    ($this->change)($all, $this->admin, [$this->custom->id])->assertSessionHasErrors('user');
    $this->post("/settings/staff/{$this->admin->id}/deactivate")->assertSessionHasErrors('user');
});

it('lets a custom role be deleted once its people are moved', function () {
    ($this->change)($this->admin, $this->officer, [$this->custom->id]);
    $officerRole = Role::where('school_id', $this->alpha->id)->where('name', 'Admissions officer')->value('id');
    ($this->change)($this->admin, $this->officer, [$officerRole]);

    $this->post("/settings/roles/{$this->custom->id}/delete")->assertSessionHasNoErrors()->assertRedirect();
    expect(Role::find($this->custom->id))->toBeNull();
});
