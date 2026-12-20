<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Sis\AttendanceMark;
use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\Enrollment;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StaffAssignment;
use App\Services\Sis\Attendance;
use Illuminate\Support\Carbon;

// Offline register sync (SIS-41). Monday 21 Dec 2026.
const SYNC_DAY = '2026-12-21';

/** A teacher who takes section A with two students, and an open register for it. Copied from the S1 fixture so this file runs alone. */
function syncFixture(): array
{
    $school = s1School('alpha', true);
    $year = s1Year($school);
    $campus = s1MainCampus($school);
    $section = s1Section($school, $year, 'A', $campus);
    $teacher = staffIn($school, 'Teacher');
    $since = Carbon::today()->subMonth()->toDateString();
    [$family] = s1Family($school, 'Sync', '0513333333');
    $a = s1Child($school, $family, 'Amal', 'Sync');
    $b = s1Child($school, $family, 'Bilal', 'Sync');
    inSchool($school, function () use ($teacher, $section, $since, $a, $b) {
        StaffAssignment::create(['user_id' => $teacher->id, 'section_id' => $section->id, 'role' => 'teacher', 'starts_on' => $since]);
        foreach ([$a, $b] as $student) {
            $enrollment = Enrollment::create([
                'student_id' => $student->id, 'academic_year_id' => $section->academic_year_id, 'campus_id' => $section->campus_id,
                'grade_id' => $section->grade_id, 'status' => 'active', 'starts_on' => $since, 'source' => 'direct',
            ]);
            SectionPlacement::create(['enrollment_id' => $enrollment->id, 'student_id' => $student->id, 'section_id' => $section->id, 'starts_on' => $since]);
        }
    });
    $register = inSchool($school, fn () => Attendance::open($section, Carbon::parse(SYNC_DAY), $teacher));

    return compact('school', 'teacher', 'register', 'a', 'b');
}

function syncPost($user, $school, $register, array $body)
{
    return test()->actingAs($user)->withSession(['school_id' => $school->id])
        ->postJson("/sis/attendance/registers/{$register->id}/sync", $body);
}

function syncCode($school, $register, $student): ?string
{
    return inSchool($school, fn () => AttendanceMark::where('register_id', $register->id)->where('student_id', $student->id)->with('code')->first()?->code?->code);
}

it('applies an offline batch once, and ignores a resend of the same batch', function () {
    ['school' => $school, 'teacher' => $teacher, 'register' => $register, 'a' => $a, 'b' => $b] = syncFixture();
    $body = [
        'client_id' => 'batch-1', 'base_version' => 0,
        'loaded' => [$a->id => 'P', $b->id => 'P'],
        'changes' => [['student_id' => $a->id, 'code' => 'A', 'reason' => 'Sick']],
        'submit' => false,
    ];

    syncPost($teacher, $school, $register, $body)->assertOk()->assertJson(['version' => 1, 'applied' => 1, 'resolvedConflicts' => 0]);
    syncPost($teacher, $school, $register, $body)->assertOk()->assertJson(['duplicate' => true]);

    expect(syncCode($school, $register, $a))->toBe('A');
    inSchool($school, fn () => expect(AttendanceRegister::find($register->id)->version)->toBe(1));
});

it('answers 409 with both codes when someone else changed a student, and applies nothing until it is resolved', function () {
    ['school' => $school, 'teacher' => $teacher, 'register' => $register, 'a' => $a, 'b' => $b] = syncFixture();
    // The register moves on while the phone is offline: the office marks Amal late.
    inSchool($school, fn () => Attendance::saveMarks($register->fresh(), [['student_id' => $a->id, 'code' => 'L', 'minutes' => 5]], $teacher));

    $body = [
        'client_id' => 'batch-2', 'base_version' => 0,
        'loaded' => [$a->id => 'P', $b->id => 'P'],
        'changes' => [
            ['student_id' => $a->id, 'code' => 'A', 'reason' => 'Sick'],
            ['student_id' => $b->id, 'code' => 'A', 'reason' => 'Sick'],
        ],
    ];

    syncPost($teacher, $school, $register, $body)->assertStatus(409)
        ->assertJson(['conflicts' => [['studentId' => $a->id, 'yours' => 'A', 'theirs' => 'L']]]);
    expect(syncCode($school, $register, $a))->toBe('L');

    // The same client_id is still usable after the conflict is answered.
    $body['resolve'] = [$a->id => 'yours'];
    syncPost($teacher, $school, $register, $body)->assertOk()->assertJson(['applied' => 2, 'resolvedConflicts' => 1]);
    expect(syncCode($school, $register, $a))->toBe('A');
    expect(syncCode($school, $register, $b))->toBe('A');
});

it('keeps the office change when the phone chooses theirs', function () {
    ['school' => $school, 'teacher' => $teacher, 'register' => $register, 'a' => $a, 'b' => $b] = syncFixture();
    inSchool($school, fn () => Attendance::saveMarks($register->fresh(), [['student_id' => $a->id, 'code' => 'L', 'minutes' => 5]], $teacher));

    syncPost($teacher, $school, $register, [
        'client_id' => 'batch-3', 'base_version' => 0,
        'loaded' => [$a->id => 'P', $b->id => 'P'],
        'changes' => [
            ['student_id' => $a->id, 'code' => 'A', 'reason' => 'Sick'],
            ['student_id' => $b->id, 'code' => 'A', 'reason' => 'Sick'],
        ],
        'resolve' => [$a->id => 'theirs'],
    ])->assertOk()->assertJson(['applied' => 1, 'resolvedConflicts' => 1]);

    expect(syncCode($school, $register, $a))->toBe('L');
    expect(syncCode($school, $register, $b))->toBe('A');
});

it('refuses a change to a submitted register without a reason, and nothing is saved', function () {
    ['school' => $school, 'teacher' => $teacher, 'register' => $register, 'a' => $a] = syncFixture();
    inSchool($school, fn () => Attendance::submit($register->fresh(), $teacher, [['student_id' => $a->id, 'code' => 'A', 'reason' => 'Sick']]));

    $homeroom = staffIn($school, 'Homeroom teacher', 'hr-sync@alpha.test');
    syncPost($homeroom, $school, $register, [
        'client_id' => 'batch-4', 'base_version' => 1,
        'loaded' => [$a->id => 'A'],
        'changes' => [['student_id' => $a->id, 'code' => 'E']],
    ])->assertStatus(422);

    expect(syncCode($school, $register, $a))->toBe('A');
});

it('does not let a staff member outside the section sync its register', function () {
    ['school' => $school, 'register' => $register, 'a' => $a] = syncFixture();
    $outsider = staffIn($school, 'Teacher', 'outsider-sync@alpha.test');

    syncPost($outsider, $school, $register, [
        'client_id' => 'batch-5', 'base_version' => 0,
        'loaded' => [$a->id => 'P'],
        'changes' => [['student_id' => $a->id, 'code' => 'A', 'reason' => 'Sick']],
    ])->assertForbidden();

    expect(syncCode($school, $register, $a))->toBe('P');
});
