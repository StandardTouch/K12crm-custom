<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Campus;
use App\Models\Section;
use App\Models\Guardian;
use App\Models\Grade;
use App\Models\Sis\CampusUser;
use App\Models\Sis\Enrollment;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StaffAssignment;
use App\Models\Student;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\Students;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;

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

it('shows a teacher only the students of the section they are assigned to', function () {
    ['school' => $school, 'teacher' => $teacher, 'a' => $a, 'b' => $b] = s1TeacherFixture();
    $this->actingAs($teacher)->withSession(['school_id' => $school->id])->get('/sis/students')
        ->assertInertia(fn (AssertableInertia $page) => $page->has('students.data', 1)->where('students.data.0.name', 'Amal Teach'));

    $this->actingAs($teacher)->withSession(['school_id' => $school->id])->get('/sis/students/'.$a->id)->assertOk();
    $this->actingAs($teacher)->withSession(['school_id' => $school->id])->get('/sis/students/'.$b->id)->assertNotFound();
});

it('refuses a teacher the register of a section they do not teach', function () {
    ['school' => $school, 'teacher' => $teacher, 'sectionTwo' => $other] = s1TeacherFixture();
    $day = Carbon::today()->toDateString();

    $this->actingAs($teacher)->withSession(['school_id' => $school->id])
        ->get("/sis/attendance/register/{$other->id}/{$day}")->assertForbidden();
});

it('stops a campus-bound registrar from seeing students at another campus', function () {
    $school = s1School('alpha', true);
    $year = s1Year($school);
    $main = s1MainCampus($school);
    $east = inSchool($school, fn () => Campus::create(['name' => 'East', 'is_demo' => false]))->id;
    $registrar = staffIn($school, 'Registrar', 'reg@alpha.test');
    inSchool($school, fn () => CampusUser::create(['user_id' => $registrar->id, 'campus_id' => $main]));

    [$familyMain] = s1Family($school, 'Mainfam', '0513333333');
    [$familyEast] = s1Family($school, 'Eastfam', '0514444444');
    $inMain = s1Child($school, $familyMain, 'Main', 'Kid');
    $inEast = s1Child($school, $familyEast, 'East', 'Kid');
    $since = Carbon::today()->subMonth()->toDateString();
    inSchool($school, function () use ($inMain, $inEast, $main, $east, $since) {
        Enrollment::create(['student_id' => $inMain->id, 'academic_year_id' => \App\Models\Sis\AcademicYear::first()->id, 'campus_id' => $main, 'grade_id' => Grade::first()->id, 'status' => 'active', 'starts_on' => $since, 'source' => 'direct']);
        Enrollment::create(['student_id' => $inEast->id, 'academic_year_id' => \App\Models\Sis\AcademicYear::first()->id, 'campus_id' => $east, 'grade_id' => Grade::first()->id, 'status' => 'active', 'starts_on' => $since, 'source' => 'direct']);
    });

    $this->actingAs($registrar)->withSession(['school_id' => $school->id])->get('/sis/students')
        ->assertInertia(fn (AssertableInertia $page) => $page->has('students.data', 1)->where('students.data.0.name', 'Main Kid'));
    $this->actingAs($registrar)->withSession(['school_id' => $school->id])->get('/sis/students/'.$inEast->id)->assertNotFound();
    inSchool($school, fn () => expect(SisPolicy::canSeeStudent($registrar, $inEast))->toBeFalse());
});

it('moves a student mid-year: the old placement ends the day before, the new one starts, old marks stay', function () {
    ['school' => $school, 'year' => $year, 'sectionOne' => $one, 'sectionTwo' => $two, 'a' => $a] = s1TeacherFixture();
    $registrar = staffIn($school, 'Registrar', 'reg2@alpha.test');
    $moveOn = Carbon::today()->startOfDay();
    $codes = \App\Services\Sis\AttendanceCodes::forSchool($school->id);
    $oldRegister = inSchool($school, function () use ($one, $a, $codes) {
        $register = \App\Models\Sis\AttendanceRegister::create(['section_id' => $one->id, 'date' => Carbon::today()->subDays(2)->toDateString(), 'session' => 'day', 'status' => 'submitted', 'submitted_at' => now()]);
        \App\Models\Sis\AttendanceMark::create(['register_id' => $register->id, 'student_id' => $a->id, 'code_id' => $codes->firstWhere('code', 'A')->id]);

        return $register;
    });

    $this->actingAs($registrar)->withSession(['school_id' => $school->id])
        ->post('/sis/students/'.$a->id.'/place', ['section_id' => $two->id, 'starts_on' => $moveOn->toDateString()])
        ->assertRedirect();

    inSchool($school, function () use ($a, $one, $two, $moveOn, $oldRegister) {
        $placements = SectionPlacement::where('student_id', $a->id)->orderBy('starts_on')->get();
        expect($placements)->toHaveCount(2)
            ->and($placements[0]->section_id)->toBe($one->id)
            ->and($placements[0]->ends_on->toDateString())->toBe($moveOn->copy()->subDay()->toDateString())
            ->and($placements[1]->section_id)->toBe($two->id)
            ->and($placements[1]->ends_on)->toBeNull()
            ->and(\App\Models\Sis\AttendanceMark::where('register_id', $oldRegister->id)->count())->toBe(1);
    });
});

it('rejects a move dated before the current placement', function () {
    ['school' => $school, 'sectionOne' => $one, 'sectionTwo' => $two, 'a' => $a] = s1TeacherFixture();
    $registrar = staffIn($school, 'Registrar', 'reg3@alpha.test');

    $this->actingAs($registrar)->withSession(['school_id' => $school->id])
        ->post('/sis/students/'.$a->id.'/place', ['section_id' => $two->id, 'starts_on' => Carbon::today()->subYear()->toDateString()])
        ->assertSessionHasErrors('section_id');
});

it('registers a student directly with a student number and a direct enrolment', function () {
    $school = s1School('alpha', true);
    $year = s1Year($school);
    $campus = s1MainCampus($school);
    $section = s1Section($school, $year, 'A', $campus);
    $registrar = staffIn($school, 'Registrar', 'reg4@alpha.test');

    $this->actingAs($registrar)->withSession(['school_id' => $school->id])->post('/sis/students', [
        'family_mode' => 'new', 'family_name' => 'Direct Family', 'guardian_name' => 'Direct Parent',
        'guardian_phone' => '0515555555', 'first_name' => 'Direct', 'last_name' => 'Child',
        'first_name_ar' => 'مباشر', 'last_name_ar' => 'طفل', 'date_of_birth' => '2018-03-03',
        'campus_id' => $campus, 'grade_id' => Grade::first()->id, 'section_id' => $section->id,
    ])->assertRedirect();

    inSchool($school, function () use ($section) {
        $student = Student::where('first_name', 'Direct')->firstOrFail();
        expect($student->student_no)->toMatch('/^AS\d{2}\d{5}$/')
            ->and($student->first_name_ar)->toBe('مباشر')
            ->and($student->guardians()->count())->toBe(1);
        $enrollment = Enrollment::where('student_id', $student->id)->firstOrFail();
        expect($enrollment->source)->toBe('direct')
            ->and($enrollment->application_id)->toBeNull()
            ->and(SectionPlacement::where('enrollment_id', $enrollment->id)->where('section_id', $section->id)->exists())->toBeTrue();
    });
});

it('gives a guardian access to their own child only', function () {
    $school = s1School('alpha', true);
    s1Year($school);
    [$familyA, $guardianA] = s1Family($school, 'Fama', '0516666661');
    [$familyB] = s1Family($school, 'Famb', '0516666662');
    $childA = s1Child($school, $familyA, 'Kid', 'A');
    $childB = s1Child($school, $familyB, 'Kid', 'B');

    inSchool($school, function () use ($guardianA, $childA, $childB) {
        expect(SisPolicy::canSeeStudent($guardianA, $childA))->toBeTrue()
            ->and(SisPolicy::canSeeStudent($guardianA, $childB))->toBeFalse();
    });
});

it('loads the SIS demo students once: sections, direct students, teacher leads and recent registers', function () {
    $school = s1School('demo-a', true);
    $admin = staffIn($school, 'School administrator');
    // One enrolled application, so the demo has a campus and grade with students to build sections for.
    [$family] = s1Family($school, 'Demo', '0517777777');
    s1Enrol($school, s1Application($school, s1Child($school, $family, 'Demo', 'Start')));

    $first = \App\Services\Sis\SisDemo::load($school);
    expect($first)->toContain(\App\Services\Sis\Demo\StudentsDemo::class);

    $counts = inSchool($school, fn () => [
        'sections' => Section::whereNotNull('academic_year_id')->count(),
        'students' => Student::where('is_demo', true)->count(),
        'registers' => \App\Models\Sis\AttendanceRegister::where('is_demo', true)->count(),
        'marks' => \App\Models\Sis\AttendanceMark::count(),
    ]);
    expect(inSchool($school, fn () => \App\Models\Sis\Handoff::where('status', 'done')->count()))->toBe(1)
        ->and($counts['sections'])->toBeGreaterThan(0)
        ->and($counts['students'])->toBeGreaterThan(0)
        ->and($counts['registers'])->toBeGreaterThan(0)
        ->and($counts['marks'])->toBeGreaterThan(0);

    \App\Services\Sis\SisDemo::load($school);
    inSchool($school, function () use ($counts) {
        expect(Section::whereNotNull('academic_year_id')->count())->toBe($counts['sections'])
            ->and(Student::where('is_demo', true)->count())->toBe($counts['students'])
            ->and(\App\Models\Sis\AttendanceRegister::where('is_demo', true)->count())->toBe($counts['registers']);
    });
    expect($admin)->not->toBeNull();
});
