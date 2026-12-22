<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

function lkGet($user, $school, string $url)
{
    return test()->actingAs($user, 'web')->withSession(['school_id' => $school->id])->getJson($url);
}

it('returns only the students the user may see, in their own school', function () {
    $f = s1TeacherFixture();
    $other = s1School('beta', true);
    [$family] = s1Family($other, 'Beta', '0599999999');
    $foreign = s1Child($other, $family, 'Amira', 'Beta');

    lkGet($f['teacher'], $f['school'], '/sis/lookup/students?q=Am')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $f['a']->id);
    lkGet($f['teacher'], $f['school'], '/sis/lookup/students?q=Bil')->assertOk()->assertJsonCount(0);
    lkGet($f['teacher'], $f['school'], "/sis/lookup/students?ids[]={$f['a']->id}&ids[]={$f['b']->id}&ids[]={$foreign->id}")
        ->assertJsonCount(1)->assertJsonPath('0.id', $f['a']->id);
});

it('returns this school staff only, without emails, and needs sis access', function () {
    $f = s1TeacherFixture();
    $other = s1School('beta', true);
    staffIn($other, 'Teacher', 'teacher-b@beta.test');

    $response = lkGet($f['teacher'], $f['school'], '/sis/lookup/staff?q=test')->assertOk();
    expect($response->json())->toHaveCount(1)->and(array_keys($response->json()[0]))->toBe(['id', 'name']);

    $outsider = staffIn($f['school'], 'Marketing', 'mk@alpha.test');
    if (! $outsider->can('sis.access')) {
        lkGet($outsider, $f['school'], '/sis/lookup/staff?q=test')->assertForbidden();
    }
});
