<?php

use App\Models\Rubric;
use App\Support\Tenant;

it('saves a rubric from the screen with its criteria parsed', function () {
    $school = makeSchool('rub-screen');
    $staff = staffIn($school, 'Admissions manager');
    Tenant::set($school);

    $this->actingAs($staff)->withSession(['school_id' => $school->id])
        ->post('/rubrics', ['name' => 'Grade 1', 'pass_percent' => 60, 'criteria' => 'Academic:10:2, Social:5:1'])
        ->assertRedirect();

    $r = Rubric::first();
    expect($r->criteria)->toHaveCount(2)->and((float) $r->criteria[0]["max"])->toBe(10.0)->and((float) $r->criteria[1]["weight"])->toBe(1.0);
});

it('refuses a rubric criterion without a weight', function () {
    $school = makeSchool('rub-bad');
    $staff = staffIn($school, 'Admissions manager');
    Tenant::set($school);

    $this->actingAs($staff)->withSession(['school_id' => $school->id])
        ->post('/rubrics', ['name' => 'Bad', 'pass_percent' => 60, 'criteria' => 'Academic:10'])
        ->assertStatus(422);
});
