<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Campus;
use App\Models\Grade;
use App\Models\Guardian;
use App\Models\Sis\AbsenceRequest;
use App\Models\Sis\AttendanceCode;
use App\Models\Sis\Enrollment;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\AttendanceMark;
use App\Models\Sis\AttendanceMarkChange;
use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\BellSchedule;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\Course;
use App\Models\Sis\Period;
use App\Models\Sis\StaffAssignment;
use App\Models\Sis\Subject;
use App\Notifications\Sis\RegisterOverdue;
use App\Services\Sis\Attendance;
use App\Services\Sis\AttendanceSchemes;
use App\Services\Sis\AttendanceStats;
use App\Services\Sis\Slots\Slots;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

// Monday 21 Dec 2026 in Dubai. The school's day cut-off is 09:30.
const LB_DAY = '2026-12-21';

/** Two sections in one year, a teacher on section A, students A (taught) and B (not). Copied from the S1 fixture so this file runs alone. */
function lbTeacherFixture(): array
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

    $campus = inSchool($school, fn () => Campus::find($campus));

    return compact('school', 'year', 'campus', 'sectionOne', 'sectionTwo', 'teacher', 'a', 'b');
}

/** The S1 teacher fixture plus a registrar, a class group (Maths 5A) taught by the teacher with student A in it. */
function lbFixture(): array
{
    $f = lbTeacherFixture();
    $registrar = staffIn($f['school'], 'Registrar', 'registrar@alpha.test');
    $group = inSchool($f['school'], function () use ($f) {
        $subject = Subject::create(['code' => 'MA', 'name_en' => 'Maths', 'name_ar' => 'رياضيات']);
        $course = Course::create(['subject_id' => $subject->id, 'grade_id' => Grade::first()->id]);
        $group = ClassGroup::create([
            'course_id' => $course->id, 'section_id' => null, 'academic_year_id' => $f['year']->id,
            'campus_id' => $f['campus']->id, 'name' => 'Maths 5A',
        ]);
        ClassGroupMember::create(['class_group_id' => $group->id, 'student_id' => $f['a']->id, 'starts_on' => Carbon::today()->subMonth()->toDateString()]);
        StaffAssignment::create(['user_id' => $f['teacher']->id, 'class_group_id' => $group->id, 'role' => 'teacher', 'starts_on' => Carbon::today()->subMonth()->toDateString()]);

        $schedule = BellSchedule::create(['name_en' => 'Standard day', 'kind' => 'normal', 'is_default' => true]);
        Period::create(['bell_schedule_id' => $schedule->id, 'name' => 'Period 1', 'starts_at' => '08:00', 'ends_at' => '08:45', 'sort' => 1]);
        Period::create(['bell_schedule_id' => $schedule->id, 'name' => 'Period 2', 'starts_at' => '08:50', 'ends_at' => '09:35', 'sort' => 2]);

        return $group;
    });

    return $f + ['registrar' => $registrar, 'group' => $group];
}

function lbAs($user, $school)
{
    return test()->actingAs($user)->withSession(['school_id' => $school->id]);
}

it('lets a registrar add a code and set a campus scheme, and refuses a teacher', function () {
    ['school' => $school, 'campus' => $campus, 'teacher' => $teacher, 'registrar' => $registrar] = lbFixture();

    lbAs($registrar, $school)->post('/sis/setup/attendance-codes', [
        'code' => 'M', 'label_en' => 'Medical appointment', 'label_ar' => 'موعد طبي', 'category' => 'excused', 'counts_present' => false, 'is_active' => true,
    ])->assertRedirect();
    lbAs($registrar, $school)->put("/sis/setup/attendance-schemes/{$campus->id}", ['scheme' => 'am_pm'])->assertRedirect();
    lbAs($registrar, $school)->put('/sis/setup/attendance-settings', [
        'cutoffDay' => '09:45', 'cutoffAm' => '09:30', 'cutoffPm' => '13:30', 'cutoffAfterPeriod' => 20,
    ])->assertRedirect();

    inSchool($school->fresh(), function () use ($campus) {
        expect(AttendanceCode::where('code', 'M')->where('category', 'excused')->exists())->toBeTrue()
            ->and(AttendanceSchemes::forCampus($campus->id))->toBe('am_pm')
            ->and(Tenant::school()->setting('sis.attendance.cutoff_after_period'))->toBe(20);
    });

    lbAs($registrar, $school)->get('/sis/setup/attendance-codes')->assertOk()
        ->assertInertia(fn ($page) => $page->has('codes')->where('campuses.0.scheme', 'am_pm'));
    lbAs($teacher, $school)->post('/sis/setup/attendance-codes', [
        'code' => 'X', 'label_en' => 'X', 'label_ar' => 'X', 'category' => 'present',
    ])->assertForbidden();
});

it('opens AM and PM registers only on a campus that takes them', function () {
    ['school' => $school, 'campus' => $campus, 'sectionOne' => $section, 'teacher' => $teacher] = lbFixture();
    $day = LB_DAY;

    lbAs($teacher, $school)->get("/sis/attendance/register/{$section->id}/{$day}?session=am")->assertNotFound();

    inSchool($school, fn () => AttendanceSchemes::setForCampus($campus, 'am_pm'));

    lbAs($teacher, $school)->get("/sis/attendance/register/{$section->id}/{$day}?session=am")->assertOk();
    lbAs($teacher, $school)->get("/sis/attendance/register/{$section->id}/{$day}?session=pm")->assertOk();
    lbAs($teacher, $school)->get("/sis/attendance/register/{$section->id}/{$day}?session=day")->assertNotFound();

    inSchool($school, fn () => expect(AttendanceRegister::where('section_id', $section->id)->pluck('session')->sort()->values()->all())->toBe(['am', 'pm']));
});

it('keeps a reason and a history for every amended mark, and refuses an amend without a reason', function () {
    ['school' => $school, 'sectionOne' => $section, 'teacher' => $teacher, 'a' => $a] = lbFixture();
    $day = LB_DAY;
    lbAs($teacher, $school)->get("/sis/attendance/register/{$section->id}/{$day}");
    $register = inSchool($school, fn () => AttendanceRegister::where('section_id', $section->id)->firstOrFail());
    lbAs($teacher, $school)->post("/sis/attendance/registers/{$register->id}/submit", ['changes' => [['student_id' => $a->id, 'code' => 'A', 'reason' => 'Sick']]])
        ->assertRedirect();

    $homeroom = staffIn($school, 'Homeroom teacher', 'hr-b@alpha.test');
    lbAs($homeroom, $school)->put("/sis/attendance/registers/{$register->id}/marks", ['changes' => [['student_id' => $a->id, 'code' => 'E']]])
        ->assertSessionHasErrors('changes');
    inSchool($school, fn () => expect(AttendanceMark::where('register_id', $register->id)->first()->code->code)->toBe('A'));

    lbAs($homeroom, $school)->put("/sis/attendance/registers/{$register->id}/marks", ['changes' => [['student_id' => $a->id, 'code' => 'E', 'reason' => 'Doctor note']]])
        ->assertRedirect();

    inSchool($school, function () use ($register, $a) {
        $change = AttendanceMarkChange::with(['oldCode', 'newCode'])->firstOrFail();
        expect($change->oldCode->code)->toBe('A')->and($change->newCode->code)->toBe('E')->and($change->reason)->toBe('Doctor note');
        expect(AttendanceRegister::find($register->id)->version)->toBeGreaterThan(1);
    });

    lbAs($homeroom, $school)->get("/sis/attendance/registers/{$register->id}")->assertOk()
        ->assertInertia(fn ($page) => $page->where('students.0.history.0.reason', 'Doctor note'));
});

it('opens a per-period register for a class group the teacher takes, seeded from its members', function () {
    ['school' => $school, 'group' => $group, 'teacher' => $teacher, 'a' => $a] = lbFixture();
    $day = LB_DAY;
    $period = inSchool($school, fn () => Period::where('name', 'Period 1')->firstOrFail());

    lbAs($teacher, $school)->get("/sis/attendance/period/{$group->id}/{$period->id}/{$day}")->assertOk();

    inSchool($school, function () use ($group, $period, $a) {
        $register = AttendanceRegister::where('class_group_id', $group->id)->firstOrFail();
        expect($register->session)->toBe('p'.$period->id)->and($register->period_id)->toBe($period->id)
            ->and($register->marks()->pluck('student_id')->all())->toBe([$a->id]);
    });

    lbAs($teacher, $school)->get('/sis/attendance?date='.$day)->assertOk()
        ->assertInertia(fn ($page) => $page->has('periodRows', 2));
});

it('flags an open register after its cut-off once, and notifies the teacher who owns it', function () {
    Notification::fake();
    ['school' => $school, 'sectionOne' => $section, 'teacher' => $teacher] = lbFixture();
    inSchool($school, fn () => Attendance::open($section, Carbon::parse(LB_DAY), $teacher));

    Carbon::setTestNow(Carbon::parse(LB_DAY.' 10:00', 'Asia/Dubai'));
    try {
        $this->artisan('sis:attendance-overdue')->assertSuccessful();
        $this->artisan('sis:attendance-overdue')->assertSuccessful();
    } finally {
        Carbon::setTestNow();
    }

    Notification::assertSentToTimes($teacher, RegisterOverdue::class, 1);
    inSchool($school, fn () => expect(AttendanceRegister::where('section_id', $section->id)->firstOrFail()->overdue_flagged_at)->not->toBeNull());
});

it('does not flag a register before its cut-off', function () {
    Notification::fake();
    ['school' => $school, 'sectionOne' => $section, 'teacher' => $teacher] = lbFixture();
    inSchool($school, fn () => Attendance::open($section, Carbon::parse(LB_DAY), $teacher));

    Carbon::setTestNow(Carbon::parse(LB_DAY.' 09:00', 'Asia/Dubai'));
    try {
        $this->artisan('sis:attendance-overdue')->assertSuccessful();
    } finally {
        Carbon::setTestNow();
    }

    Notification::assertNothingSent();
});

it('lets a guardian ask for absence, and refuses a guardian of another child', function () {
    ['school' => $school, 'a' => $a, 'b' => $b] = lbFixture();
    $guardian = inSchool($school, fn () => Guardian::where('family_id', $a->family_id)->firstOrFail());
    $otherGuardian = inSchool($school, fn () => Guardian::where('family_id', $b->family_id)->firstOrFail());

    $this->actingAs($guardian, 'parent')->post("/parent/sis/children/{$a->id}/absence-requests", [
        'date_from' => LB_DAY, 'reason' => 'sick', 'sessions' => 'all', 'note' => 'Fever',
    ])->assertSessionHas('success');
    $this->actingAs($otherGuardian, 'parent')->post("/parent/sis/children/{$a->id}/absence-requests", [
        'date_from' => LB_DAY, 'reason' => 'sick',
    ])->assertForbidden();

    inSchool($school, function () use ($a) {
        $request = AbsenceRequest::where('student_id', $a->id)->get();
        expect($request)->toHaveCount(1)->and($request->first()->status)->toBe('pending');
    });
});

it('pre-fills registers with excused once staff approve an absence request', function () {
    ['school' => $school, 'sectionOne' => $section, 'teacher' => $teacher, 'registrar' => $registrar, 'a' => $a] = lbFixture();
    $guardian = inSchool($school, fn () => Guardian::where('family_id', $a->family_id)->firstOrFail());
    $day = LB_DAY;
    $request = inSchool($school, fn () => AbsenceRequest::create([
        'student_id' => $a->id, 'guardian_id' => $guardian->id, 'date_from' => $day, 'date_to' => $day,
        'sessions' => 'all', 'reason' => 'sick', 'status' => 'pending',
    ]));

    lbAs($registrar, $school)->post("/sis/attendance/requests/{$request->id}/decide", ['decision' => 'approved', 'decision_note' => 'OK'])
        ->assertRedirect();

    lbAs($teacher, $school)->get("/sis/attendance/register/{$section->id}/{$day}")->assertOk();
    inSchool($school, function () use ($section, $a) {
        $mark = AttendanceMark::with('code')->whereHas('register', fn ($q) => $q->where('section_id', $section->id))->where('student_id', $a->id)->firstOrFail();
        expect($mark->code->code)->toBe('E')->and($mark->reason)->toBe('sick');
    });
});

it('lists unexplained absences for follow-up until someone follows them up', function () {
    ['school' => $school, 'sectionOne' => $section, 'teacher' => $teacher, 'registrar' => $registrar, 'a' => $a] = lbFixture();
    $day = Carbon::today()->toDateString();
    lbAs($teacher, $school)->get("/sis/attendance/register/{$section->id}/{$day}");
    $register = inSchool($school, fn () => AttendanceRegister::where('section_id', $section->id)->firstOrFail());
    lbAs($teacher, $school)->post("/sis/attendance/registers/{$register->id}/submit", ['changes' => [['student_id' => $a->id, 'code' => 'A']]]);

    lbAs($registrar, $school)->get('/sis/attendance/follow-ups')->assertOk()->assertInertia(fn ($page) => $page->has('rows', 1));
    $mark = inSchool($school, fn () => AttendanceMark::where('student_id', $a->id)->firstOrFail());

    inSchool($school, fn () => expect(AttendanceStats::forStudent($a, Carbon::today()->subDays(7), Carbon::today())['present_pct'])->toBe(0.0));

    lbAs($registrar, $school)->post("/sis/attendance/follow-ups/{$mark->id}", ['note' => 'Called the family'])->assertRedirect();
    lbAs($registrar, $school)->get('/sis/attendance/follow-ups')->assertInertia(fn ($page) => $page->has('rows', 0));
});

it('shows the attendance tab and parent section only to people who may see the child', function () {
    ['school' => $school, 'teacher' => $teacher, 'a' => $a, 'b' => $b] = lbFixture();
    $guardian = inSchool($school, fn () => Guardian::where('family_id', $a->family_id)->firstOrFail());
    $otherGuardian = inSchool($school, fn () => Guardian::where('family_id', $b->family_id)->firstOrFail());

    inSchool($school, function () use ($teacher, $guardian, $otherGuardian, $a, $b) {
        $tabs = Slots::for(Slots::STUDENT_TABS, $teacher, $a);
        expect(Slots::find($tabs, 'attendance'))->not->toBeNull();
        expect(Slots::find(Slots::for(Slots::STUDENT_TABS, $teacher, $b), 'attendance'))->toBeNull();
        expect(Slots::find(Slots::for(Slots::PARENT_SECTIONS, $guardian, $a), 'attendance'))->not->toBeNull();
        expect(Slots::find(Slots::for(Slots::PARENT_SECTIONS, $otherGuardian, $a), 'attendance'))->toBeNull();
        expect(Slots::for(Slots::HOME_WIDGETS, $teacher))->not->toBeEmpty();
    });
});
