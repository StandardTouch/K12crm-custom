<?php

require_once __DIR__.'/../../Support/SisGradebookHelpers.php';

use App\Models\Sis\AuditLog;
use App\Models\Sis\PeriodLock;
use App\Services\Sis\Gradebook;
use App\Services\Sis\Sis;

function guFixture(bool $schoolWide = false): array
{
    $f = gbFixture();
    $f['principal'] = staffIn($f['school'], 'Principal');
    inSchool($f['school'], fn () => Gradebook::lock($schoolWide ? null : $f['group'], $f['period'], $f['head'], 'End of term'));

    return $f;
}

function guUnlock($test, array $f, $user, array $data = [])
{
    return $test->actingAs($user)->withSession(['school_id' => $f['school']->id])->post('/sis/gradebook/unlock', $data + [
        'class_group_id' => $f['group']->id, 'grading_period_id' => $f['period']->id, 'reason' => 'Wrong lock date',
    ]);
}

it('lets a Principal unlock a class group lock with a reason and audits it', function () {
    $f = guFixture();

    guUnlock($this, $f, $f['principal'])->assertSessionHasNoErrors();

    inSchool($f['school'], function () use ($f) {
        expect(PeriodLock::count())->toBe(0)
            ->and(Gradebook::isLocked($f['group'], $f['period']))->toBeFalse()
            ->and(AuditLog::where('action', 'sis.grades.unlock')->first()->after['reason'])->toBe('Wrong lock date');
    });
});

it('requires a reason to lock and to unlock', function () {
    $f = guFixture();

    guUnlock($this, $f, $f['principal'], ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($f['head'])->withSession(['school_id' => $f['school']->id])
        ->post('/sis/gradebook/lock', ['class_group_id' => $f['group']->id, 'grading_period_id' => $f['period']->id])
        ->assertSessionHasErrors('reason');
});

it('refuses a head of department', function () {
    $f = guFixture();

    guUnlock($this, $f, $f['head'])->assertForbidden();
    inSchool($f['school'], fn () => expect(PeriodLock::count())->toBe(1));
});

it('refuses a class group unlock under a school-wide lock, and unlocks the whole period', function () {
    $f = guFixture(true);

    guUnlock($this, $f, $f['principal'])->assertSessionHasErrors(['unlock' => __('sis_gradebook.error_school_lock')]);
    guUnlock($this, $f, $f['principal'], ['class_group_id' => null])->assertSessionHasNoErrors();
    inSchool($f['school'], fn () => expect(PeriodLock::count())->toBe(0));
});

it('gives a school B user 404 unlocking a school A period', function () {
    $f = guFixture();
    $b = s1School('gu-other', true);
    $outsider = staffIn($b, 'Principal');

    guUnlock($this, ['school' => $b] + $f, $outsider)->assertNotFound();
});

it('gives the School administrator the unlock permission through ensureRoles', function () {
    $school = s1School('gu-roles', true);
    Sis::ensureRoles($school);
    $admin = staffIn($school, 'School administrator');

    expect(inSchool($school, fn () => $admin->fresh()->can('sis_grades.unlock')))->toBeTrue();
});
