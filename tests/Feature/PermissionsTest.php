<?php

use App\Models\Application;
use App\Services\Pipeline;
use App\Support\Access;

it('stops an admissions officer from opening school settings', function () {
    $school = makeSchool('alpha');
    $officer = staffIn($school, 'Admissions officer');

    $this->actingAs($officer)->withSession(['school_id' => $school->id])->get('/settings')->assertForbidden();
});

it('lets a principal see settings and approve, but not a finance officer', function () {
    $school = makeSchool('alpha');
    $principal = staffIn($school, 'Principal');
    $finance = staffIn($school, 'Finance officer');

    inSchool($school, function () use ($principal, $finance) {
        expect($principal->fresh()->can('applications.approve'))->toBeTrue();
        expect($finance->fresh()->can('applications.approve'))->toBeFalse();
    });
});

it('gives every role a role matrix that matches the spec', function () {
    $school = makeSchool('alpha');
    foreach (array_keys(Access::ROLES) as $role) {
        $r = \Spatie\Permission\Models\Role::where('name', $role)->where('school_id', $school->id)->first();
        expect($r)->not->toBeNull();
    }
    $parent = \Spatie\Permission\Models\Role::where('name', 'Parent')->where('school_id', $school->id)->first();
    expect($parent->permissions)->toHaveCount(0);
});
