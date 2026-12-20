<?php

require_once __DIR__.'/../../Support/SisLaneEHelpers.php';

use App\Models\Sis\Enrollment;
use App\Models\Sis\RolloverItem;
use App\Models\Sis\RolloverRun;
use App\Models\Sis\SectionPlacement;
use App\Models\Student;
use App\Services\Sis\Rollover;
use App\Services\Sis\SisBackup;
use App\Services\Sis\SisRuleException;

/** Builds the four students of the scenario: promote, withdraw, decision, graduate (last grade). */
function eRolloverScenario(string $slug): array
{
    $e = eSchool($slug);
    $school = $e['school'];
    $students = [];
    foreach (['Ahmad' => ['Confirmed', 3], 'Bassam' => ['Not returning', 3], 'Cyrus' => [null, 3], 'Dalia' => ['Confirmed', 4]] as $first => [$status, $grade]) {
        [$family] = s1Family($school, "Family {$first}", '05'.random_int(10000000, 99999999));
        $child = s1Child($school, $family, $first, 'Test');
        $gradeModel = $grade === 3 ? $e['grade3'] : $e['grade4'];
        eEnrol($school, $e['from'], $child, $e['campus']->id, $gradeModel->id);
        if ($status) {
            eRenewal($school, $child, $status, $status === 'Not returning' ? 'Moving' : null);
        }
        $students[$first] = $child;
    }
    // Ahmad sits in section A of grade 3 now, and the next year has section A in grade 4.
    $secFrom = s1Section($school, $e['from'], 'A', $e['campus']->id, $e['grade3']->id);
    $secTo = s1Section($school, $e['to'], 'A', $e['campus']->id, $e['grade4']->id);
    inSchool($school, fn () => SectionPlacement::create([
        'school_id' => $school->id, 'enrollment_id' => Enrollment::where('student_id', $students['Ahmad']->id)->value('id'),
        'student_id' => $students['Ahmad']->id, 'section_id' => $secFrom->id, 'starts_on' => '2026-09-01',
    ]));

    return $e + ['students' => $students, 'secTo' => $secTo];
}

it('proposes an action per student from the re-enrolment records and the grade order', function () {
    $e = eRolloverScenario('rollpreview');

    $run = inSchool($e['school'], fn () => Rollover::preview($e['from'], $e['to']));

    inSchool($e['school'], function () use ($run, $e) {
        $items = RolloverItem::where('run_id', $run->id)->get()->keyBy('student_id');
        expect($items[$e['students']['Ahmad']->id]->proposed_action)->toBe('promote')
            ->and($items[$e['students']['Ahmad']->id]->next_grade_id)->toBe($e['grade4']->id)
            ->and($items[$e['students']['Ahmad']->id]->next_section_id)->toBe($e['secTo']->id)
            ->and($items[$e['students']['Bassam']->id]->proposed_action)->toBe('withdraw')
            ->and($items[$e['students']['Cyrus']->id]->proposed_action)->toBe('decision')
            ->and($items[$e['students']['Dalia']->id]->proposed_action)->toBe('graduate');

        expect(Rollover::summary($run))->toMatchArray(['promote' => 1, 'withdraw' => 1, 'graduate' => 1, 'needsDecision' => 1]);
    });
});

it('will not apply while a row needs a decision, and applies once that row is left as is', function () {
    $e = eRolloverScenario('rollapply');
    $run = inSchool($e['school'], fn () => Rollover::preview($e['from'], $e['to']));

    inSchool($e['school'], function () use ($run, $e) {
        expect(fn () => Rollover::apply($run))->toThrow(SisRuleException::class);

        RolloverItem::where('run_id', $run->id)->where('student_id', $e['students']['Cyrus']->id)->update(['chosen_action' => 'leave']);
        $done = Rollover::apply($run->fresh());

        expect($done->status)->toBe('done')
            ->and($done->backup_path)->not->toBeNull()
            ->and(is_file($done->backup_path))->toBeTrue();

        // Ahmad moved on, his old enrolment is kept and closed.
        $ahmad = $e['students']['Ahmad']->id;
        expect(Enrollment::where('student_id', $ahmad)->count())->toBe(2)
            ->and(Enrollment::where('student_id', $ahmad)->where('academic_year_id', $e['to']->id)->where('status', 'active')->value('grade_id'))->toBe($e['grade4']->id)
            ->and(Enrollment::where('student_id', $e['students']['Bassam']->id)->value('status'))->toBe('withdrawn')
            ->and(Student::find($e['students']['Dalia']->id)->sis_status)->toBe('graduated')
            ->and(Enrollment::where('student_id', $e['students']['Cyrus']->id)->value('status'))->toBe('active');

        // A new preview only lists students still enrolled in the from-year (Cyrus, left as is), and adds no enrolment.
        $again = Rollover::preview($e['from'], $e['to']);
        expect(RolloverItem::where('run_id', $again->id)->pluck('student_id')->all())->toBe([$e['students']['Cyrus']->id])
            ->and(Enrollment::where('academic_year_id', $e['to']->id)->where('status', 'active')->count())->toBe(1);

        @unlink($done->backup_path);
    });
});

it('keeps failed rows visible and retries only them', function () {
    $e = eRolloverScenario('rollretry');
    $run = inSchool($e['school'], fn () => Rollover::preview($e['from'], $e['to']));

    inSchool($e['school'], function () use ($run, $e) {
        RolloverItem::where('run_id', $run->id)->where('student_id', $e['students']['Cyrus']->id)->update(['chosen_action' => 'leave']);
        // Break Ahmad's row on purpose: promote with no target grade.
        RolloverItem::where('run_id', $run->id)->where('student_id', $e['students']['Ahmad']->id)->update(['next_grade_id' => null]);

        $failed = Rollover::apply($run->fresh());
        expect($failed->status)->toBe('failed')
            ->and(RolloverItem::where('run_id', $run->id)->where('student_id', $e['students']['Ahmad']->id)->value('status'))->toBe('failed')
            ->and(RolloverItem::where('run_id', $run->id)->where('student_id', $e['students']['Bassam']->id)->value('status'))->toBe('applied');

        RolloverItem::where('run_id', $run->id)->where('student_id', $e['students']['Ahmad']->id)->update(['next_grade_id' => $e['grade4']->id]);
        $fixed = Rollover::retry($failed, null);

        expect($fixed->status)->toBe('done')
            ->and(Enrollment::where('student_id', $e['students']['Ahmad']->id)->where('status', 'active')->count())->toBe(1)
            ->and(Enrollment::where('student_id', $e['students']['Bassam']->id)->count())->toBe(1);

        @unlink($fixed->backup_path);
    });
});

it('lets a preview be cancelled and refuses to apply a cancelled one', function () {
    $e = eRolloverScenario('rollcancel');
    $run = inSchool($e['school'], fn () => Rollover::preview($e['from'], $e['to']));

    inSchool($e['school'], function () use ($run) {
        Rollover::cancel($run);
        expect(RolloverRun::find($run->id)->status)->toBe('cancelled')
            ->and(fn () => Rollover::apply($run->fresh()))->toThrow(SisRuleException::class);
    });
});

it('refuses a to-year that is closed', function () {
    $e = eRolloverScenario('rollclosed');
    $e['to']->forceFill(['status' => 'closed'])->save();

    inSchool($e['school'], fn () => expect(fn () => Rollover::preview($e['from'], $e['to']->fresh()))->toThrow(SisRuleException::class));
});

it('writes and reads back a backup of the school, and a restore only adds missing rows', function () {
    $e = eRolloverScenario('rollbackup');
    $path = inSchool($e['school'], fn () => SisBackup::write($e['school']));

    expect(is_file($path))->toBeTrue();
    $data = SisBackup::read($path);
    expect($data['school_id'])->toBe($e['school']->id)
        ->and(count($data['students']))->toBe(4)
        ->and(count($data['tables']['sis_enrollments']))->toBe(4);

    inSchool($e['school'], function () use ($e, $data) {
        expect(SisBackup::restore($e['school'], $data, true))->toBe([]);

        $enrollmentId = $data['tables']['sis_enrollments'][0]['id'];
        Enrollment::whereKey($enrollmentId)->forceDelete();
        expect(SisBackup::restore($e['school'], $data, true)['sis_enrollments'] ?? 0)->toBe(1)
            ->and(Enrollment::whereKey($enrollmentId)->exists())->toBeFalse();

        expect(SisBackup::restore($e['school'], $data)['sis_enrollments'] ?? 0)->toBe(1)
            ->and(Enrollment::whereKey($enrollmentId)->exists())->toBeTrue();
        expect(SisBackup::restore($e['school'], $data))->toBe([]);
    });

    @unlink($path);
});

it('shows the rollover page to registrars, forbids teachers, and is a 404 with SIS off', function () {
    $e = eRolloverScenario('rollpage');
    $registrar = staffIn($e['school'], 'Registrar');
    $teacher = staffIn($e['school'], 'Teacher');
    $off = eSchool('rollpageoff', false);
    $offUser = staffIn($off['school'], 'Registrar');

    $this->actingAs($registrar)->withSession(['school_id' => $e['school']->id])
        ->get('/sis/rollover?from='.$e['from']->id.'&to='.$e['to']->id)->assertOk();
    $this->actingAs($teacher)->withSession(['school_id' => $e['school']->id])
        ->get('/sis/rollover')->assertForbidden();
    $this->actingAs($offUser)->withSession(['school_id' => $off['school']->id])
        ->get('/sis/rollover')->assertNotFound();
});
