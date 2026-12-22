<?php

use App\Models\Inquiry;
use App\Models\School;
use App\Models\User;
use App\Services\Assignment;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->alpha = makeSchool('alpha');
    $this->bravo = makeSchool('bravo');
    $this->officer = staffIn($this->alpha, 'Admissions officer');
});

it('leaves a deactivated membership out of schools() but keeps it in allSchools()', function () {
    DB::table('school_user')->where('school_id', $this->alpha->id)->where('user_id', $this->officer->id)
        ->update(['active' => false, 'deactivated_at' => now()]);

    $fresh = User::find($this->officer->id);

    expect($fresh->schools()->pluck('schools.id')->all())->toBe([])
        ->and($fresh->allSchools()->pluck('schools.id')->all())->toBe([$this->alpha->id]);
});

it('leaves a deactivated officer out of lead availability', function () {
    expect(Assignment::availableOfficerIds($this->alpha->id)->all())->toContain($this->officer->id);

    DB::table('school_user')->where('school_id', $this->alpha->id)->where('user_id', $this->officer->id)
        ->update(['active' => false]);

    expect(Assignment::availableOfficerIds($this->alpha->id)->all())->not->toContain($this->officer->id);
});

it('gives leads to a custom role that grants inquiries.assign', function () {
    $custom = Role::create(['name' => 'Lead desk', 'guard_name' => 'web', 'school_id' => $this->alpha->id]);
    $custom->givePermissionTo('inquiries.assign');

    $desk = User::create(['name' => 'Desk', 'email' => 'desk@alpha.test', 'password' => bcrypt('secret')]);
    $desk->allSchools()->attach($this->alpha->id);
    DB::table('model_has_roles')->insert([
        'role_id' => $custom->id, 'school_id' => $this->alpha->id, 'model_type' => User::class, 'model_id' => $desk->id,
    ]);

    expect(Assignment::officerQuery($this->alpha->id)->pluck('users.id')->all())->toContain($desk->id);
});

it('does not give leads to a super admin linked to the school', function () {
    $super = User::create(['name' => 'Root', 'email' => 'root@platform.test', 'password' => bcrypt('secret'), 'is_super_admin' => true]);
    $super->allSchools()->attach($this->alpha->id);
    $role = Role::where('school_id', $this->alpha->id)->where('name', 'Admissions officer')->first();
    DB::table('model_has_roles')->insert(['role_id' => $role->id, 'school_id' => $this->alpha->id, 'model_type' => User::class, 'model_id' => $super->id]);

    expect(Assignment::officerQuery($this->alpha->id)->pluck('users.id')->all())->not->toContain($super->id);
});
