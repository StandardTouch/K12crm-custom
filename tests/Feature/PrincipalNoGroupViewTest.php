<?php

require_once __DIR__.'/../Support/SisS1Helpers.php';

use App\Support\Access;

it('gives a principal 403 on the group dashboard, and keeps it for the group administrator', function () {
    $school = makeSchool('png');
    $principal = staffIn($school, 'Principal');
    $group = staffIn($school, 'Group administrator');

    $this->actingAs($principal)->withSession(['school_id' => $school->id])->get('/group')->assertForbidden();
    $this->actingAs($group)->withSession(['school_id' => $school->id])->get('/group')->assertOk();
});

it('never puts the need-to-know permissions into a *.view grant', function () {
    expect(array_intersect(Access::expand(['*.view']), Access::NEED_TO_KNOW))->toBe([]);
    expect(array_diff(Access::NEED_TO_KNOW, Access::expand(['*'])))->toBe([]);
});

it('gives Principal and Group administrator sis.access', function () {
    expect(Access::expand(Access::ROLES['Principal']))->toContain('sis.access')
        ->and(Access::expand(Access::ROLES['Group administrator']))->toContain('sis.access');

    $school = s1School('png-sis', true);
    $principal = staffIn($school, 'Principal');
    $this->actingAs($principal)->withSession(['school_id' => $school->id])->get('/sis')->assertOk();
});
