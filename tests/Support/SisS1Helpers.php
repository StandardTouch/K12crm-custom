<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Family;
use App\Models\Grade;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Section;
use App\Models\Sis\AcademicYear;
use App\Models\Student;
use App\Models\Sis\Enrollment;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StaffAssignment;
use Illuminate\Support\Carbon;
use App\Services\Pipeline;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;

/** Phase 5 (SIS) slice 1 test fixtures. Shared by the S1 feature tests. */

function s1Year(School $school, ?int $campusId = null): AcademicYear
{
    return inSchool($school, fn () => AcademicYear::create([
        'campus_id' => $campusId, 'name' => '2026-2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30', 'status' => 'active',
    ]));
}

function s1Campus(School $school, string $name = 'Main'): Campus
{
    return inSchool($school, fn () => Campus::firstOrCreate(['name' => $name], ['is_demo' => false]));
}

/** @return array{0: Family, 1: Guardian} */
function s1Family(School $school, string $name, string $phone): array
{
    return inSchool($school, function () use ($name, $phone) {
        $email = strtolower(str_replace(' ', '', $name)).random_int(1, 999999).'@example.test';
        $family = Family::create(['name' => $name, 'primary_phone' => $phone, 'primary_email' => $email]);
        $guardian = Guardian::create([
            'family_id' => $family->id, 'name' => 'Parent '.$name, 'email' => $email, 'password' => Hash::make('secret'),
            'is_primary' => true, 'relationship' => 'Parent',
        ]);

        return [$family, $guardian];
    });
}

function s1Child(School $school, Family $family, string $first, string $last, string $dob = '2018-05-04', ?string $nationalId = null): Student
{
    return inSchool($school, fn () => Student::create([
        'family_id' => $family->id, 'first_name' => $first, 'last_name' => $last, 'date_of_birth' => $dob,
        'national_id' => $nationalId,
    ]));
}

/** An application for a child, at stage Registration Pending (one step before Enrolled). */
function s1Application(School $school, Student $student, ?int $campusId = null, ?int $gradeId = null, int $academicYear = 2026): Application
{
    return inSchool($school, function () use ($school, $student, $campusId, $gradeId, $academicYear) {
        return Application::create([
            'school_id' => $school->id, 'ref_no' => 'APP-'.random_int(100000, 999999), 'student_id' => $student->id,
            'family_id' => $student->family_id, 'campus_id' => $campusId ?? Campus::first()->id,
            'grade_id' => $gradeId ?? Grade::first()->id, 'academic_year' => $academicYear,
            'stage' => 'Registration Pending', 'is_demo' => false,
        ]);
    });
}

/** Moves an application to Enrolled through the real Pipeline, with SIS on or off for the school. */
function s1Enrol(School $school, Application $app): Application
{
    return inSchool($school, fn () => Pipeline::move($app->fresh(), 'Enrolled', null, null, true));
}

function s1Section(School $school, AcademicYear $year, string $name, ?int $campusId = null, ?int $gradeId = null): Section
{
    return inSchool($school, fn () => Section::create([
        'campus_id' => $campusId ?? Campus::first()->id, 'grade_id' => $gradeId ?? Grade::first()->id,
        'academic_year' => 2026, 'academic_year_id' => $year->id, 'name' => $name, 'max_seats' => 24, 'enrolled' => 0,
    ]));
}

function s1MainCampus(School $school): int
{
    return inSchool($school, fn () => Campus::first()->id);
}

/** A school with its roles and one campus, SIS on or off. */
function s1School(string $slug, bool $on): School
{
    $school = makeSchool($slug);
    if ($on) {
        $school->forceFill(['sis_enabled' => true, 'sis_enabled_at' => now()])->save();
    }

    return $school->fresh();
}

/** Two sections in one year. Student A is in section 1 (taught by the teacher), B in section 2 (not taught). */
function s1TeacherFixture(): array
{
    $school = s1School('alpha', true);
    $year = s1Year($school);
    $campus = s1MainCampus($school);
    $sectionOne = s1Section($school, $year, 'A', $campus);
    $sectionTwo = s1Section($school, $year, 'B', $campus);
    $teacher = staffIn($school, 'Teacher');
    $since = Carbon::today()->subMonth()->toDateString();

    [$familyA] = s1Family($school, 'Teach', '0511111111');
    [$familyB] = s1Family($school, 'Other', '0512222222');
    $a = s1Child($school, $familyA, 'Amal', 'Teach');
    $b = s1Child($school, $familyB, 'Bilal', 'Other');

    inSchool($school, function () use ($teacher, $sectionOne, $since, $a, $b, $sectionTwo) {
        StaffAssignment::create(['user_id' => $teacher->id, 'section_id' => $sectionOne->id, 'role' => 'teacher', 'starts_on' => $since]);
        foreach ([[$a, $sectionOne], [$b, $sectionTwo]] as [$student, $section]) {
            $enrollment = Enrollment::create([
                'student_id' => $student->id, 'academic_year_id' => $section->academic_year_id, 'campus_id' => $section->campus_id,
                'grade_id' => $section->grade_id, 'status' => 'active', 'starts_on' => $since, 'source' => 'direct',
            ]);
            SectionPlacement::create(['enrollment_id' => $enrollment->id, 'student_id' => $student->id, 'section_id' => $section->id, 'starts_on' => $since]);
        }
    });

    return compact('school', 'year', 'campus', 'sectionOne', 'sectionTwo', 'teacher', 'a', 'b');
}
