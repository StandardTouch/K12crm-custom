<?php

use App\Models\Campus;
use App\Models\User;
use App\Rules\SchoolExists;
use App\Rules\SchoolStaff;
use App\Support\Tenant;
use Illuminate\Support\Facades\Validator;

beforeEach(function () {
    $this->alpha = makeSchool('alpha');
    $this->bravo = makeSchool('bravo');
    $this->alphaOfficer = staffIn($this->alpha, 'Admissions officer');
    $this->bravoOfficer = staffIn($this->bravo, 'Admissions officer');
});

it('SchoolExists accepts a row from the current school only', function () {
    Tenant::set($this->bravo);
    $bravoCampus = Campus::create(['name' => 'Bravo campus']);
    Tenant::set($this->alpha);
    $alphaCampus = Campus::create(['name' => 'Alpha campus']);

    $passes = fn ($id) => Validator::make(['campus_id' => $id], ['campus_id' => [new SchoolExists('campuses')]])->passes();

    expect($passes($alphaCampus->id))->toBeTrue();
    expect($passes($bravoCampus->id))->toBeFalse();
    expect($passes(999999))->toBeFalse();
    // Empty input is left to `required`, as with any non-implicit Laravel rule.
    expect(Validator::make(['campus_id' => ''], ['campus_id' => ['required', new SchoolExists('campuses')]])->passes())->toBeFalse();
    Tenant::clear();
});

it('SchoolExists fails when there is no current school', function () {
    Tenant::clear();
    expect(Validator::make(['x' => 1], ['x' => [new SchoolExists('campuses')]])->passes())->toBeFalse();
});

it('SchoolStaff accepts staff of this school and refuses other schools, students and the super admin', function () {
    $student = staffIn($this->alpha, 'Student');
    $super = User::create(['name' => 'Super', 'email' => 'super@alpha.test', 'password' => bcrypt('secret'), 'is_super_admin' => true]);
    $super->schools()->attach($this->alpha->id);

    Tenant::set($this->alpha);
    $passes = fn ($id) => Validator::make(['teacher_id' => $id], ['teacher_id' => [new SchoolStaff]])->passes();

    expect($passes($this->alphaOfficer->id))->toBeTrue();
    expect($passes($this->bravoOfficer->id))->toBeFalse();
    expect($passes($student->id))->toBeFalse();
    expect($passes($super->id))->toBeFalse();
    expect($passes('abc'))->toBeFalse();
    Tenant::clear();
});

it('User::staffOf lists only this school staff and nothing without a school', function () {
    $ids = User::query()->staffOf($this->alpha->id)->pluck('users.id')->all();

    expect($ids)->toContain($this->alphaOfficer->id);
    expect($ids)->not->toContain($this->bravoOfficer->id);
    expect(User::query()->staffOf(null)->count())->toBe(0);
});
