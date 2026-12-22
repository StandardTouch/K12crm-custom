<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Services\Sis\SisNav;
use Inertia\Testing\AssertableInertia;

function shGet($test, $school, $user)
{
    return $test->actingAs($user)->withSession(['school_id' => $school->id])->get('/sis/setup')->assertOk();
}

it('orders the steps and marks the first unfinished one as next', function () {
    $school = s1School('sh-a', true);
    $registrar = staffIn($school, 'Registrar');

    shGet($this, $school, $registrar)->assertInertia(fn (AssertableInertia $p) => $p
        ->where('next', 'years')->where('progress.done', 0)->where('cards.0.key', 'years')->where('cards.0.step', 1));

    s1Year($school);
    shGet($this, $school, $registrar)->assertInertia(fn (AssertableInertia $p) => $p
        ->where('cards.0.done', true)->where('next', 'calendar'));
});

it('counts only this school', function () {
    $school = s1School('sh-b', true);
    s1Year(s1School('sh-c', true));
    $registrar = staffIn($school, 'Registrar');

    shGet($this, $school, $registrar)->assertInertia(fn (AssertableInertia $p) => $p->where('cards.0.done', false)->where('progress.done', 0));
});

it('gives every SIS nav item a group and keeps the order', function () {
    $school = s1School('sh-d', true);
    $registrar = staffIn($school, 'Registrar');
    $teacher = staffIn($school, 'Teacher');

    $nav = fn ($user) => inSchool($school, fn () => SisNav::share($user->fresh(), $school, '')['nav']);

    $mine = collect($nav($registrar));
    expect($mine->every(fn ($i) => isset($i['group'])))->toBeTrue()
        ->and($mine->firstWhere('label', 'sis_nav.placement')['group'])->toBe('students')
        ->and($mine->first()['label'])->toBe('sis_nav.home')
        ->and(collect($nav($teacher))->firstWhere('label', 'sis_nav.placement'))->toBeNull();
});
