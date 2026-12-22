<?php

require_once __DIR__.'/../../Support/SisLaneEHelpers.php';

use App\Jobs\Sis\RunImportBatch;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Sis\AttendanceMark;
use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\ImportBatch;
use App\Models\Sis\ImportRow;
use App\Models\Sis\SectionPlacement;
use App\Models\Student;
use App\Services\Sis\Imports;
use App\Services\Sis\SisRuleException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

const IQ_STUDENTS = "student_no,first_name,last_name,date_of_birth,family_name,guardian_name,guardian_phone\n"
    ."AS2600001,Omar,Khalid,04/05/2018,Khalid family,Khalid Ali,0501234567\n";

function iqBatch(School $school, string $type, string $csv): ImportBatch
{
    $file = UploadedFile::fake()->createWithContent("{$type}.csv", $csv);

    return inSchool($school, function () use ($file, $type) {
        $batch = Imports::upload($file, $type, 'dmy', null);

        return Imports::preview(Imports::saveMapping($batch, $batch->mapping));
    });
}

function iqAs($user, $school)
{
    return test()->actingAs($user, 'web')->withSession(['school_id' => $school->id]);
}

it('queues a run, and the job imports it', function () {
    Queue::fake();
    $e = eSchool('iqqueue');
    $user = staffIn($e['school'], 'Registrar', 'r@iq.test');
    $batch = iqBatch($e['school'], 'students', IQ_STUDENTS);

    iqAs($user, $e['school'])->post("/sis/import/{$batch->id}/run")->assertSessionHas('success');
    Queue::assertPushed(RunImportBatch::class);
    inSchool($e['school'], fn () => expect($batch->fresh()->status)->toBe('queued'));

    (new RunImportBatch($e['school']->id, $batch->id, $user->id))->handle();
    inSchool($e['school'], fn () => expect($batch->fresh()->status)->toBe('done'));
});

it('undoes only what the batch created, latest batch first', function () {
    $e = eSchool('iqundo');
    $user = staffIn($e['school'], 'Registrar', 'r@iq.test');
    $first = iqBatch($e['school'], 'students', IQ_STUDENTS);
    inSchool($e['school'], fn () => Imports::run($first, $user));
    $second = iqBatch($e['school'], 'students', str_replace(['AS2600001', 'Omar'], ['AS2600002', 'Lina'], IQ_STUDENTS));
    inSchool($e['school'], fn () => Imports::run($second, $user));

    inSchool($e['school'], function () use ($first, $second, $user) {
        expect(Imports::publicIds(ImportRow::where('batch_id', $first->id)->first()->created_ids))->not->toHaveKeys(['_new', 'links'])
            ->and(fn () => Imports::undo($first->fresh(), $user))->toThrow(SisRuleException::class);

        expect(Imports::undo($second->fresh(), $user))->toBe(['undone' => 1, 'blocked' => 0])
            ->and(Student::where('student_no', 'AS2600002')->exists())->toBeFalse()
            ->and(Family::count())->toBe(1)->and(Guardian::count())->toBe(1);

        expect(Imports::undo($first->fresh(), $user))->toBe(['undone' => 1, 'blocked' => 0])
            ->and(Student::count())->toBe(0)->and(Family::count())->toBe(0)->and(Guardian::count())->toBe(0);
    });
});

it('keeps a student who is used elsewhere, and guards the undo route', function () {
    $e = eSchool('iqblock');
    $user = staffIn($e['school'], 'Registrar', 'r@iq.test');
    $batch = iqBatch($e['school'], 'students', IQ_STUDENTS);
    inSchool($e['school'], fn () => Imports::run($batch, $user));
    $student = inSchool($e['school'], fn () => Student::firstOrFail());
    eEnrol($e['school'], $e['from'], $student, $e['campus']->id, $e['grade3']->id);

    $teacher = staffIn($e['school'], 'Teacher', 't@iq.test');
    iqAs($teacher, $e['school'])->post("/sis/import/{$batch->id}/undo")->assertForbidden();
    $other = eSchool('iqother');
    iqAs(staffIn($other['school'], 'Registrar', 'r2@iq.test'), $other['school'])->post("/sis/import/{$batch->id}/undo")->assertNotFound();

    iqAs($user, $e['school'])->post("/sis/import/{$batch->id}/undo")->assertSessionHas('success');
    inSchool($e['school'], fn () => expect(Student::count())->toBe(1)
        ->and(ImportRow::where('batch_id', $batch->id)->first()->errors[0]['field'])->toBe('undo'));
});

it('imports past attendance and refuses future dates, closed days and repeats', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-21 10:00', 'Asia/Dubai'));
    $e = eSchool('iqatt');
    $user = staffIn($e['school'], 'Registrar', 'r@iq.test');
    $students = iqBatch($e['school'], 'students', IQ_STUDENTS);
    inSchool($e['school'], fn () => Imports::run($students, $user));
    $student = inSchool($e['school'], fn () => Student::firstOrFail());
    $section = s1Section($e['school'], $e['from'], 'A', $e['campus']->id, $e['grade3']->id);
    $enrollment = eEnrol($e['school'], $e['from'], $student, $e['campus']->id, $e['grade3']->id);
    inSchool($e['school'], fn () => SectionPlacement::create(['enrollment_id' => $enrollment->id, 'student_id' => $student->id, 'section_id' => $section->id, 'starts_on' => '2026-09-01']));

    $batch = iqBatch($e['school'], 'attendance', "student_no,date,code\nAS2600001,14/12/2026,P\nAS2600001,19/12/2026,P\nAS2600001,28/12/2026,P\nAS2600001,14/12/2026,P\n");
    inSchool($e['school'], function () use ($batch, $user) {
        Imports::run($batch, $user);
        expect(ImportRow::where('batch_id', $batch->id)->orderBy('row_number')->pluck('status')->all())->toBe(['ok', 'error', 'error', 'error'])
            ->and(AttendanceRegister::where('status', 'submitted')->count())->toBe(1)->and(AttendanceMark::count())->toBe(1);
        Imports::undo($batch->fresh(), $user);
        expect(AttendanceMark::count())->toBe(0)->and(AttendanceRegister::count())->toBe(0);
    });
    Carbon::setTestNow();
});
