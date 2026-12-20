<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Grade;
use App\Models\Sis\AttendanceMark;
use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\Enrollment;
use App\Models\Sis\MedicalAlert;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StaffAssignment;
use App\Models\Sis\StudentAccount;
use App\Services\Sis\AttendanceCodes;
use App\Services\Sis\Safety;
use App\Services\Sis\Slots\Slots;
use App\Services\Sis\StudentPortal;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;

/** A school with a Grade 6 and a Grade 3 student (each with an enrolment), a registrar, and a teacher of the Grade 6 student. */
function s5Fixture(): array
{
    $school = s1School('portal', true);
    $year = s1Year($school);
    $campus = s1MainCampus($school);
    $g6 = inSchool($school, fn () => Grade::create(['name' => 'Grade 6', 'sort_order' => 6, 'min_age' => 11, 'max_age' => 12]));
    $g3 = Grade::first();
    $section6 = inSchool($school, fn () => \App\Models\Section::create(['campus_id' => $campus, 'grade_id' => $g6->id, 'academic_year' => 2026,
        'academic_year_id' => $year->id, 'name' => 'G6A', 'max_seats' => 24, 'enrolled' => 0]));
    $section3 = s1Section($school, $year, 'G3A', $campus, $g3->id);
    $teacher = staffIn($school, 'Teacher', 'teacher-portal@portal.test');
    $registrar = staffIn($school, 'Registrar', 'reg-portal@portal.test');
    $since = Carbon::today()->subMonth()->toDateString();

    [$f6] = s1Family($school, 'Sixth', '0600000001');
    [$f3] = s1Family($school, 'Third', '0600000002');
    $six = s1Child($school, $f6, 'Yara', 'Sixth');
    $three = s1Child($school, $f3, 'Ali', 'Third');
    inSchool($school, function () use ($six, $three) {
        $six->forceFill(['student_no' => 'AS2600101'])->save();
        $three->forceFill(['student_no' => 'AS2600102'])->save();
    });
    inSchool($school, function () use ($six, $three, $section6, $section3, $since, $teacher, $g6, $g3, $year, $campus) {
        StaffAssignment::create(['user_id' => $teacher->id, 'section_id' => $section6->id, 'role' => 'teacher', 'starts_on' => $since]);
        foreach ([[$six, $section6, $g6], [$three, $section3, $g3]] as [$st, $sec, $grade]) {
            $e = Enrollment::create(['student_id' => $st->id, 'academic_year_id' => $year->id, 'campus_id' => $campus, 'grade_id' => $grade->id,
                'status' => 'active', 'starts_on' => $since, 'source' => 'direct']);
            SectionPlacement::create(['enrollment_id' => $e->id, 'student_id' => $st->id, 'section_id' => $sec->id, 'starts_on' => $since]);
        }
    });

    return compact('school', 'year', 'campus', 'six', 'three', 'section6', 'teacher', 'registrar');
}

it('turns a portal login on for a Grade 6 student, and refuses a Grade 3 student', function () {
    $fx = s5Fixture();
    $response = $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/students/{$fx['six']->id}/portal/enable");
    $response->assertSessionHasNoErrors();
    $message = $response->getSession()->get('success');
    expect($message)->toContain('Temporary password');
    preg_match('/password: ([a-z0-9]+)\./i', $message, $m);
    expect($m[1] ?? null)->not->toBeNull();

    inSchool($fx['school'], function () use ($fx) {
        $account = StudentAccount::where('student_id', $fx['six']->id)->firstOrFail();
        expect($account->username)->toBe($fx['six']->fresh()->student_no)->and($account->enabled)->toBeTrue()
            ->and(StudentPortal::minGradeSort(\App\Models\School::find($fx['school']->id)))->toBe(6);
    });

    $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/students/{$fx['three']->id}/portal/enable")->assertSessionHasErrors('portal');
    inSchool($fx['school'], fn () => expect(StudentAccount::where('student_id', $fx['three']->id)->exists())->toBeFalse());

    $this->actingAs($fx['teacher'])->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/students/{$fx['six']->id}/portal/reset")->assertForbidden();
});

it('lets the student sign in, see only their own home, and sign out', function () {
    $fx = s5Fixture();
    $password = null;
    $response = $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/students/{$fx['six']->id}/portal/enable");
    preg_match('/password: ([a-z0-9]+)\./i', $response->getSession()->get('success'), $m);
    $password = $m[1];
    $username = inSchool($fx['school'], fn () => $fx['six']->fresh()->student_no);

    // Wrong password, and a school without SIS, both get the same message.
    $this->post('/student/login', ['school' => $fx['school']->slug, 'username' => $username, 'password' => 'nope'])
        ->assertSessionHasErrors('username');
    $this->post('/student/login', ['school' => 'nowhere', 'username' => $username, 'password' => $password])
        ->assertSessionHasErrors('username');

    $this->post('/student/login', ['school' => $fx['school']->slug, 'username' => $username, 'password' => $password])
        ->assertRedirect('/student')->assertSessionHasNoErrors();
    $this->assertAuthenticated('student');

    $this->get('/student')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('data.student.name', 'Yara Sixth')
        ->where('data.timetable', [])
        ->where('data.grades', [])
        ->where('data.attendance.total', 0));

    $this->post('/student/logout')->assertRedirect('/student/login');
    $this->assertGuest('student');
});

it('does not let a student sign in once the login is turned off', function () {
    $fx = s5Fixture();
    $response = $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/students/{$fx['six']->id}/portal/enable");
    preg_match('/password: ([a-z0-9]+)\./i', $response->getSession()->get('success'), $m);
    $username = inSchool($fx['school'], fn () => $fx['six']->fresh()->student_no);

    $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/students/{$fx['six']->id}/portal/disable")->assertSessionHasNoErrors();

    $this->post('/student/login', ['school' => $fx['school']->slug, 'username' => $username, 'password' => $m[1]])
        ->assertSessionHasErrors('username');
});

it('shows attendance this term from the student marks', function () {
    $fx = s5Fixture();
    $codes = AttendanceCodes::forSchool($fx['school']->id);
    inSchool($fx['school'], function () use ($fx, $codes) {
        $register = AttendanceRegister::create(['section_id' => $fx['section6']->id, 'date' => Carbon::today()->toDateString(), 'session' => 'day', 'status' => 'submitted', 'submitted_at' => now()]);
        AttendanceMark::create(['register_id' => $register->id, 'student_id' => $fx['six']->id, 'code_id' => $codes->firstWhere('code', 'P')->id]);
    });
    $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/students/{$fx['six']->id}/portal/enable");
    $username = inSchool($fx['school'], fn () => $fx['six']->fresh()->student_no);
    $account = inSchool($fx['school'], fn () => StudentAccount::where('username', $username)->firstOrFail());

    $data = inSchool($fx['school'], fn () => StudentPortal::home($account));
    expect($data['attendance'])->toBe(['present' => 1, 'absent' => 0, 'total' => 1]);
});

it('shows staff "My day" with their classes, the register due, alerts in their class, and birthdays', function () {
    $fx = s5Fixture();
    inSchool($fx['school'], function () use ($fx) {
        MedicalAlert::create(['student_id' => $fx['six']->id, 'severity' => 'high', 'condition' => 'Asthma', 'visible_to' => 'teachers', 'active' => true]);
        MedicalAlert::create(['student_id' => $fx['three']->id, 'severity' => 'low', 'condition' => 'Other class', 'visible_to' => 'all_staff', 'active' => true]);
        \App\Models\Student::where('id', $fx['six']->id)->update(['date_of_birth' => Carbon::today()->subYears(11)->toDateString()]);
    });

    $this->actingAs($fx['teacher'])->withSession(['school_id' => $fx['school']->id])->get('/sis')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('widgets', fn ($w) => true));

    $teacher = $fx['teacher'];
    $props = inSchool($fx['school'], function () use ($teacher) {
        return collect(Slots::for(Slots::HOME_WIDGETS, $teacher))->first(fn ($w) => $w->key() === 'my_day')->props($teacher);
    });
    expect($props['classes'])->toHaveCount(1)
        ->and($props['classes'][0]['register'])->toBe('due')
        ->and($props['alerts'])->toHaveCount(1)
        ->and($props['alerts'][0]['condition'])->toBe('Asthma')
        ->and($props['birthdays'])->toHaveCount(1)
        ->and(Safety::levelsFor($teacher))->toContain('teachers');
});
