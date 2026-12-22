<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Sis\AcademicYear;
use App\Models\Sis\AuditLog;
use App\Models\Sis\Enrollment;
use App\Models\Sis\Handoff;
use App\Models\Sis\SectionPlacement;
use App\Models\Student;
use App\Services\Sis\Handoffs;
use Illuminate\Support\Carbon;

function iyNextYear($school): AcademicYear
{
    return inSchool($school, fn () => AcademicYear::create(['name' => '2027-2028', 'starts_on' => '2027-09-01', 'ends_on' => '2028-06-30', 'status' => 'draft']));
}

/** An enrolled application with a waiting handoff. */
function iyQueued(string $slug, int $intake = 2026, array $attrs = [], array $student = []): array
{
    $school = s1School($slug, true);
    s1Year($school);
    [$family] = s1Family($school, 'Intake', '0503010101');
    $child = s1Child($school, $family, 'Sara', 'Intake');
    inSchool($school, fn () => $student ? $child->update($student) : null);
    $app = s1Application($school, $child, null, null, $intake);
    inSchool($school, fn () => $attrs ? $app->update($attrs) : null);
    s1Enrol($school, $app);

    return compact('school', 'child', 'app');
}

function iyApprove($school): Handoff
{
    return inSchool($school, fn () => Handoffs::approve(Handoff::first()));
}

afterEach(fn () => Carbon::setTestNow());

it('enrols a 2027 application into the 2027-2028 year, not the active 2026-2027 year', function () {
    Carbon::setTestNow('2027-02-10');
    $f = iyQueued('iy-next', 2027);
    $next = iyNextYear($f['school']);

    expect(iyApprove($f['school'])->status)->toBe('done');
    inSchool($f['school'], function () use ($next) {
        $enrollment = Enrollment::first();
        expect($enrollment->academic_year_id)->toBe($next->id)
            ->and($enrollment->starts_on->toDateString())->toBe('2027-09-01');
    });
});

it('fails with error_code no_year when the intake year is missing, and retry succeeds after the year is added', function () {
    $f = iyQueued('iy-missing', 2027);
    $handoff = iyApprove($f['school']);
    expect($handoff->status)->toBe('failed')->and($handoff->error_code)->toBe('no_year')->and($handoff->error)->toContain('academic year 2027 ');

    iyNextYear($f['school']);
    $registrar = staffIn($f['school'], 'Registrar');
    $this->actingAs($registrar)->withSession(['school_id' => $f['school']->id])
        ->post('/sis/handoff/'.$handoff->id.'/retry')->assertRedirect();

    $fresh = inSchool($f['school'], fn () => Handoff::first());
    expect($fresh->status)->toBe('done')->and($fresh->error_code)->toBeNull();
});

it('starts the enrolment and placement on the handoff date, not the first day of the year', function () {
    Carbon::setTestNow('2027-02-10');
    $school = s1School('iy-date', true);
    $year = s1Year($school);
    $section = s1Section($school, $year, 'A', s1MainCampus($school));
    [$family] = s1Family($school, 'Date', '0503020202');
    $child = s1Child($school, $family, 'Dana', 'Date');
    $app = s1Application($school, $child);
    inSchool($school, fn () => $app->update(['section_id' => $section->id]));
    s1Enrol($school, $app);
    iyApprove($school);

    inSchool($school, function () {
        expect(Enrollment::first()->starts_on->toDateString())->toBe('2027-02-10')
            ->and(SectionPlacement::first()->starts_on->toDateString())->toBe('2027-02-10');
    });
});

it('uses the year start when the handoff happens before the year starts', function () {
    Carbon::setTestNow('2026-06-01');
    $f = iyQueued('iy-before');
    iyApprove($f['school']);

    inSchool($f['school'], fn () => expect(Enrollment::first()->starts_on->toDateString())->toBe('2026-09-01'));
});

it('copies identity answers from the application without overwriting', function () {
    $f = iyQueued('iy-copy', 2026, ['answers' => [
        'nationality' => 'Omani', 'national_id' => '12345678', 'passport_no' => 'P123', 'gender' => 'Female', 'student_first_name_ar' => 'سارة',
    ]], ['nationality' => 'Emirati']);

    expect(iyApprove($f['school'])->status)->toBe('done');
    inSchool($f['school'], function () use ($f) {
        $student = Student::find($f['child']->id);
        expect($student->gender)->toBe('female')->and($student->national_id)->toBe('12345678')
            ->and($student->first_name_ar)->toBe('سارة')->and($student->nationality)->toBe('Emirati');

        $log = AuditLog::where('action', 'student.identity_from_application')->first();
        expect($log->after['fields'])->toContain('national_id', 'gender')
            ->and(json_encode($log->after))->not->toContain('12345678');
    });
});

it('skips a section from another grade instead of placing the child there', function () {
    $school = s1School('iy-grade', true);
    $year = s1Year($school);
    $other = inSchool($school, fn () => \App\Models\Grade::create(['name' => 'Grade 4', 'sort_order' => 4, 'min_age' => 9, 'max_age' => 10]));
    $section = s1Section($school, $year, 'A', s1MainCampus($school), $other->id);
    [$family] = s1Family($school, 'Grade', '0503030303');
    $child = s1Child($school, $family, 'Gina', 'Grade');
    $app = s1Application($school, $child, null, inSchool($school, fn () => \App\Models\Grade::where('sort_order', 3)->value('id')));
    inSchool($school, fn () => $app->update(['section_id' => $section->id]));
    s1Enrol($school, $app);

    expect(iyApprove($school)->status)->toBe('done');
    inSchool($school, fn () => expect(SectionPlacement::count())->toBe(0));
});
