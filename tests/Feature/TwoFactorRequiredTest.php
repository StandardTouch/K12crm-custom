<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(fn () => config(['auth.require_two_factor' => true]));

function tfSuper(): User
{
    $u = new User;
    $u->forceFill(['name' => 'Platform', 'email' => 'tf-'.uniqid().'@standardtouch.test', 'password' => bcrypt('x'), 'is_super_admin' => true])->save();

    return $u;
}

it('is off by default, so two-factor stays optional', function () {
    config(['auth.require_two_factor' => (bool) env('AUTH_REQUIRE_TWO_FACTOR', false)]);
    $this->actingAs(tfSuper())->get('/platform/schools')->assertOk();
});

it('sends a super admin without 2FA to the security page when the rule is on', function () {
    $this->actingAs(tfSuper())->get('/platform/schools')->assertRedirect('/security');
});

it('lets the super admin open the security page', function () {
    $this->actingAs(tfSuper())->get('/security')->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('twoFactorRequired', true));
});

it('sends a school administrator of a live school to /security, but not in a demo school or for other roles', function () {
    $school = makeSchool('tf-live');
    $admin = staffIn($school, 'School administrator');
    $officer = staffIn($school, 'Admissions officer');

    $this->actingAs($admin)->withSession(['school_id' => $school->id])->get('/')->assertOk();
    $school->forceFill(['is_demo' => false])->save();
    $this->actingAs($admin)->withSession(['school_id' => $school->id])->get('/')->assertRedirect('/security');
    $this->actingAs($officer)->withSession(['school_id' => $school->id])->get('/')->assertOk();
});

it('lets a confirmed 2FA user through', function () {
    $super = tfSuper();
    $super->forceFill(['two_factor_confirmed_at' => now()])->save();
    $this->actingAs($super)->get('/platform/schools')->assertOk();
});
