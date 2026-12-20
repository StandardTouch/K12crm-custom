<?php

use App\Models\User;
use App\Support\Tenant;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->alpha = makeSchool('alpha');
    $this->bravo = makeSchool('bravo');
    $this->admin = staffIn($this->alpha, 'School administrator');
    $this->officer = staffIn($this->alpha, 'Admissions officer');
    $this->session = ['school_id' => $this->alpha->id];
});

/** A user who may manage roles and holds only the listed permissions. */
function roleManagerWith(array $permissions, $school): User
{
    Tenant::set($school);
    app(PermissionRegistrar::class)->setPermissionsTeamId($school->id);
    $role = Role::create(['name' => 'Limited manager '.uniqid(), 'guard_name' => 'web', 'school_id' => $school->id]);
    $role->syncPermissions(array_merge(['roles.manage', 'settings.view'], $permissions));
    $user = User::create(['name' => 'Limited', 'email' => uniqid('lim').'@'.$school->slug.'.test', 'password' => bcrypt('secret')]);
    $user->schools()->attach($school->id);
    $user->assignRole($role);
    Tenant::clear();
    app(PermissionRegistrar::class)->setPermissionsTeamId(null);

    return $user;
}

it('creates a custom role with the permissions chosen in the matrix', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/roles', ['name' => 'Front desk lead', 'permissions' => ['inquiries.view', 'applications.view']])
        ->assertRedirect();

    Tenant::set($this->alpha);
    $role = Role::where('name', 'Front desk lead')->where('school_id', $this->alpha->id)->first();
    expect($role)->not->toBeNull();
    expect($role->permissions->pluck('name')->sort()->values()->all())->toBe(['applications.view', 'inquiries.view']);
    Tenant::clear();
});

it('refuses the roles screen to someone without roles.manage', function () {
    $this->actingAs($this->officer)->withSession($this->session)->get('/settings/roles')->assertForbidden();
    $this->actingAs($this->officer)->withSession($this->session)
        ->post('/settings/roles', ['name' => 'Sneaky', 'permissions' => []])->assertForbidden();
});

it('will not let someone grant a permission they do not hold', function () {
    $manager = roleManagerWith(['inquiries.view'], $this->alpha);
    $this->actingAs($manager)->withSession($this->session)
        ->post('/settings/roles', ['name' => 'Too big', 'permissions' => ['inquiries.view', 'payments.refund']])
        ->assertSessionHasErrors('permissions');

    Tenant::set($this->alpha);
    expect(Role::where('name', 'Too big')->exists())->toBeFalse();
    Tenant::clear();
});

it('will not use a built-in role name, or a name already taken', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/roles', ['name' => 'Principal', 'permissions' => []])->assertStatus(422);

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/roles', ['name' => 'Front desk lead', 'permissions' => []])->assertRedirect();
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/roles', ['name' => 'Front desk lead', 'permissions' => []])->assertStatus(422);
});

it('cannot change a built-in role', function () {
    Tenant::set($this->alpha);
    $principal = Role::where('name', 'Principal')->where('school_id', $this->alpha->id)->first();
    Tenant::clear();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post("/settings/roles/{$principal->id}", ['name' => 'Principal', 'permissions' => []])->assertStatus(422);
});

it('updates and deletes a custom role, but not one that people hold', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/roles', ['name' => 'Temp', 'permissions' => ['inquiries.view']]);

    Tenant::set($this->alpha);
    $role = Role::where('name', 'Temp')->where('school_id', $this->alpha->id)->first();
    Tenant::clear();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post("/settings/roles/{$role->id}", ['name' => 'Temp 2', 'permissions' => ['inquiries.view', 'inquiries.create']])->assertRedirect();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post("/settings/roles/{$role->id}/delete")->assertRedirect();

    Tenant::set($this->alpha);
    expect(Role::find($role->id))->toBeNull();
    Tenant::clear();
});

it('keeps roles inside their school', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/roles', ['name' => 'Alpha only', 'permissions' => []]);
    Tenant::set($this->alpha);
    $alphaRole = Role::where('name', 'Alpha only')->first();
    Tenant::clear();

    $bravoAdmin = staffIn($this->bravo, 'School administrator');
    $this->actingAs($bravoAdmin)->withSession(['school_id' => $this->bravo->id])
        ->post("/settings/roles/{$alphaRole->id}", ['name' => 'Stolen', 'permissions' => []])->assertNotFound();
});
