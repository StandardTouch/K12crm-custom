<?php

require_once __DIR__.'/SisS1Helpers.php';

use App\Models\Grade;
use App\Models\ReenrolmentCycle;
use App\Models\ReenrolmentRecord;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\Enrollment;
use App\Models\Student;
use App\Models\School;

/** Phase 5 (SIS) lane E fixtures: two years (current and next), grades 3 and 4, and enrolled students. */
function eSchool(string $slug, bool $on = true): array
{
    $school = s1School($slug, $on);
    $campus = inSchool($school, fn () => \App\Models\Campus::first());
    [$from, $to, $grade3, $grade4] = inSchool($school, function () use ($school) {
        $from = AcademicYear::create(['name' => '2026-2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30', 'status' => 'active']);
        $to = AcademicYear::create(['name' => '2027-2028', 'starts_on' => '2027-09-01', 'ends_on' => '2028-06-30', 'status' => 'draft']);
        $grade3 = Grade::where('sort_order', 3)->first();
        $grade4 = Grade::firstOrCreate(['name' => 'Grade 4'], ['sort_order' => 4, 'min_age' => 9, 'max_age' => 10]);

        return [$from, $to, $grade3, $grade4];
    });

    return compact('school', 'campus', 'from', 'to', 'grade3', 'grade4');
}

/** Enrols a student in the current year, active from 1 Sep 2026. */
function eEnrol(School $school, AcademicYear $year, Student $student, int $campusId, int $gradeId): Enrollment
{
    return inSchool($school, fn () => Enrollment::create([
        'school_id' => $school->id, 'student_id' => $student->id, 'academic_year_id' => $year->id,
        'campus_id' => $campusId, 'grade_id' => $gradeId, 'status' => 'active', 'starts_on' => $year->starts_on->toDateString(),
        'source' => 'direct',
    ]));
}

/** A re-enrolment cycle for the year that starts in 2027, with one record per student. */
function eRenewal(School $school, Student $student, string $status, ?string $reason = null): ReenrolmentRecord
{
    return inSchool($school, function () use ($school, $student, $status, $reason) {
        $cycle = ReenrolmentCycle::firstOrCreate(['academic_year' => 2027], ['school_id' => $school->id, 'status' => 'Open']);

        return ReenrolmentRecord::create([
            'school_id' => $school->id, 'cycle_id' => $cycle->id, 'student_id' => $student->id,
            'family_id' => $student->family_id, 'status' => $status, 'reason' => $reason,
        ]);
    });
}
