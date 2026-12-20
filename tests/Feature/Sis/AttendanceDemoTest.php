<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Sis\AbsenceRequest;
use App\Models\Sis\AttendanceCode;
use App\Models\Sis\ConsentForm;
use App\Models\Sis\Notice;
use App\Services\Sis\SisDemo;
use App\Support\Tenant;

it('loads the attendance and family demo once, even when run twice', function () {
    $school = s1School('demo-b', true);
    $year = s1Year($school);
    $campus = s1MainCampus($school);
    $section = s1Section($school, $year, 'A', $campus);
    $teacher = staffIn($school, 'Teacher');
    [$family] = s1Family($school, 'Demo', '0511111111');
    $student = s1Child($school, $family, 'Demo', 'Child');
    inSchool($school, function () use ($section, $student, $year) {
        $enrollment = \App\Models\Sis\Enrollment::create([
            'student_id' => $student->id, 'academic_year_id' => $year->id, 'campus_id' => $section->campus_id,
            'grade_id' => $section->grade_id, 'status' => 'active', 'starts_on' => now()->subMonth()->toDateString(), 'source' => 'direct',
        ]);
        \App\Models\Sis\SectionPlacement::create(['enrollment_id' => $enrollment->id, 'student_id' => $student->id, 'section_id' => $section->id, 'starts_on' => now()->subMonth()->toDateString()]);
    });
    expect($teacher)->not->toBeNull();

    SisDemo::load($school);
    SisDemo::load($school);

    inSchool($school, function () {
        expect(AttendanceCode::where('code', 'M')->where('is_demo', true)->exists())->toBeTrue();
        expect(Notice::where('is_demo', true)->count())->toBe(2);
        expect(ConsentForm::where('is_demo', true)->count())->toBe(1);
        expect(AbsenceRequest::where('is_demo', true)->count())->toBe(2);
        expect(Tenant::school()->fresh()->setting('sis.alerts.absence.enabled'))->toBeTrue();
    });
});
