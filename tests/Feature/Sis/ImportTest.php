<?php

require_once __DIR__.'/../../Support/SisLaneEHelpers.php';

use App\Models\Family;
use App\Models\Guardian;
use App\Models\Sis\Enrollment;
use App\Models\Sis\ImportBatch;
use App\Models\Sis\ImportRow;
use App\Models\Sis\SectionPlacement;
use App\Models\School;
use App\Models\Student;
use App\Services\Sis\Imports;
use App\Services\Sis\SisRuleException;
use Illuminate\Http\UploadedFile;

/** Uploads CSV text as a batch, maps it by its headers and returns the batch. */
function importBatch(School $school, string $type, string $csv, string $dateFormat = 'dmy'): ImportBatch
{
    $file = UploadedFile::fake()->createWithContent("{$type}.csv", $csv);

    return inSchool($school, function () use ($file, $type, $dateFormat) {
        $batch = Imports::upload($file, $type, $dateFormat, null);

        return Imports::saveMapping($batch, $batch->mapping);
    });
}

it('maps headers in English and Arabic and imports students with families and guardians, no CRM application', function () {
    $e = eSchool('impstudents');
    $csv = "رقم الطالب,first_name,last_name,date_of_birth,family_name,guardian_name,guardian_phone\n"
        ."AS2600001,Omar,Khalid,04/05/2018,Khalid family,Khalid Ali,0501234567\n"
        ."AS2600002,Lina,Khalid,06/07/2019,Khalid family,Khalid Ali,0501234567\n";

    $batch = importBatch($e['school'], 'students', $csv);
    expect($batch->mapping['0'])->toBe('student_no');

    inSchool($e['school'], function () use ($batch) {
        $batch = Imports::preview($batch);
        expect($batch->row_count)->toBe(2)
            ->and(ImportRow::where('batch_id', $batch->id)->pluck('status')->unique()->all())->toBe(['pending']);

        $batch = Imports::run($batch);
        expect($batch->status)->toBe('done')
            ->and(Student::where('student_no', 'AS2600001')->exists())->toBeTrue()
            ->and(Family::where('name', 'Khalid family')->count())->toBe(1)
            ->and(Guardian::count())->toBe(1)
            ->and(Enrollment::count())->toBe(0)
            ->and(Student::where('student_no', 'AS2600002')->first()->family_id)->toBe(Student::where('student_no', 'AS2600001')->first()->family_id);
        expect(ImportRow::where('batch_id', $batch->id)->first()->created_ids['student'])->toBeInt();
    });
});

it('refuses impossible dates, and a re-upload of a corrected file imports only the fixed rows', function () {
    $e = eSchool('impreupload');
    $bad = "student_no,first_name,last_name,date_of_birth,family_name,guardian_name,guardian_phone\n"
        ."AS2600010,Yara,Saad,31/02/2018,Saad family,Saad Ali,0502000001\n"
        ."AS2600011,Hadi,Saad,05/03/2018,Saad family,Saad Ali,0502000001\n";
    $first = importBatch($e['school'], 'students', $bad);

    inSchool($e['school'], function () use ($first) {
        $first = Imports::run(Imports::preview($first));
        $errors = ImportRow::where('batch_id', $first->id)->where('status', 'error')->first();
        expect($first->status)->toBe('failed')
            ->and($errors->errors[0]['field'])->toBe('date_of_birth')
            ->and(Student::count())->toBe(1);
    });

    $fixed = "student_no,first_name,last_name,date_of_birth,family_name,guardian_name,guardian_phone\n"
        ."AS2600010,Yara,Saad,01/03/2018,Saad family,Saad Ali,0502000001\n"
        ."AS2600011,Hadi,Saad,05/03/2018,Saad family,Saad Ali,0502000001\n";
    $second = importBatch($e['school'], 'students', $fixed);

    inSchool($e['school'], function () use ($second) {
        $second = Imports::run(Imports::preview($second));
        expect($second->totals['skipped'])->toBe(1)
            ->and($second->totals['ok'])->toBe(1)
            ->and(Student::count())->toBe(2);
        // Hadi was imported in the first run, so the same row is skipped here. Yara was never imported and is new.
        expect(ImportRow::where('batch_id', $second->id)->where('status', 'skipped')->count())->toBe(1);
    });
});

it('stops a child who looks like an existing student as a duplicate, and imports only when told to create', function () {
    $e = eSchool('impdup');
    [$family] = s1Family($e['school'], 'Ghani', '0503000001');
    s1Child($e['school'], $family, 'Tariq', 'Ghani', '2018-04-02');

    $csv = "student_no,first_name,last_name,date_of_birth,family_name,guardian_name,guardian_phone\n"
        ."AS2600020,Tariq,Ghani,02/04/2018,Other family,Other Parent,0503999999\n";
    $batch = importBatch($e['school'], 'students', $csv);

    inSchool($e['school'], function () use ($batch) {
        $batch = Imports::preview($batch);
        $row = ImportRow::where('batch_id', $batch->id)->first();
        expect($row->status)->toBe('duplicate');

        $batch = Imports::run($batch);
        expect($batch->totals['duplicate'])->toBe(1)
            ->and(Student::where('student_no', 'AS2600020')->exists())->toBeFalse();

        Imports::choose($row->fresh(), 'create');
        $batch = Imports::run($batch->fresh());
        expect(Student::where('student_no', 'AS2600020')->exists())->toBeTrue();
    });
});

it('creates enrolments with section placements from the enrolments file', function () {
    $e = eSchool('impenrol');
    [$family] = s1Family($e['school'], 'Badr', '0504000001');
    $child = s1Child($e['school'], $family, 'Sami', 'Badr');
    $child->forceFill(['student_no' => 'AS2600030'])->save();
    $section = s1Section($e['school'], $e['from'], 'B', $e['campus']->id, $e['grade3']->id);

    $csv = "student_no,academic_year,campus,grade,section,starts_on\n"
        ."AS2600030,2026-2027,Main,Grade 3,B,01/09/2026\n"
        ."AS2600099,2026-2027,Main,Grade 3,B,01/09/2026\n";
    $batch = importBatch($e['school'], 'enrollments', $csv);

    inSchool($e['school'], function () use ($batch, $child, $section) {
        $batch = Imports::run(Imports::preview($batch));
        $enrollment = Enrollment::where('student_id', $child->id)->first();
        expect($enrollment->source)->toBe('import')
            ->and($enrollment->application_id)->toBeNull()
            ->and(SectionPlacement::where('enrollment_id', $enrollment->id)->where('section_id', $section->id)->exists())->toBeTrue()
            ->and(ImportRow::where('batch_id', $batch->id)->where('status', 'error')->count())->toBe(1);
    });
});

it('refuses a file that does not map the required fields, and checks the permission', function () {
    $e = eSchool('impmap');
    $file = UploadedFile::fake()->createWithContent('x.csv', "first_name,last_name\nA,B\n");

    inSchool($e['school'], function () use ($file) {
        $batch = Imports::upload($file, 'students', 'dmy', null);
        expect(fn () => Imports::saveMapping($batch, $batch->mapping))->toThrow(SisRuleException::class);
    });

    $teacher = staffIn($e['school'], 'Teacher');
    $registrar = staffIn($e['school'], 'Registrar');
    $this->actingAs($teacher)->withSession(['school_id' => $e['school']->id])->get('/sis/import')->assertForbidden();
    $this->actingAs($registrar)->withSession(['school_id' => $e['school']->id])->get('/sis/import')->assertOk();
    $this->actingAs($registrar)->withSession(['school_id' => $e['school']->id])
        ->get('/sis/import/template/students?format=csv')->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
});
