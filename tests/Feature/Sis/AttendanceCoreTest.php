<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Sis\AttendanceMark;
use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\AttendanceCode;
use App\Models\Sis\AuditLog;
use App\Models\Sis\StaffAssignment;
use App\Services\Sis\AttendanceCodes;
use Illuminate\Support\Carbon;

/** A school with one section, a teacher assigned to it, and two students placed in it. */
function s1AttendanceFixture(): array
{
    $fixture = s1TeacherFixture();

    return $fixture;
}

beforeEach(fn () => Carbon::setTestNow(Carbon::parse('2026-12-21 08:00', 'Asia/Dubai')));
afterEach(fn () => Carbon::setTestNow());

it('seeds the five default codes per school on first use', function () {
    $school = s1School('alpha', true);
    inSchool($school, function () {
        $codes = AttendanceCodes::forSchool();
        expect($codes->pluck('code')->all())->toBe(['P', 'A', 'L', 'E', 'ED'])
            ->and($codes->firstWhere('code', 'A')->label_ar)->toBe('غائب');
        AttendanceCodes::forSchool();
        expect(AttendanceCode::count())->toBe(5);
    });
});

it('opens the register with everyone Present, then stores the marks and submits', function () {
    ['school' => $school, 'sectionOne' => $section, 'teacher' => $teacher, 'a' => $a] = s1AttendanceFixture();
    $day = Carbon::today()->toDateString();

    $this->actingAs($teacher)->withSession(['school_id' => $school->id])
        ->get("/sis/attendance/register/{$section->id}/{$day}")->assertOk();

    $register = inSchool($school, fn () => AttendanceRegister::where('section_id', $section->id)->where('date', $day)->firstOrFail());
    inSchool($school, fn () => expect(AttendanceMark::where('register_id', $register->id)->first()->code->code)->toBe('P'));

    $this->actingAs($teacher)->withSession(['school_id' => $school->id])
        ->post("/sis/attendance/registers/{$register->id}/submit", ['changes' => [
            ['student_id' => $a->id, 'code' => 'A', 'reason' => 'Sick'],
        ]])->assertRedirect();

    inSchool($school, function () use ($register, $a, $teacher) {
        $register->refresh();
        expect($register->status)->toBe('submitted')
            ->and($register->taken_by)->toBe($teacher->id)
            ->and($register->submitted_at)->not->toBeNull();
        $mark = AttendanceMark::where('register_id', $register->id)->where('student_id', $a->id)->firstOrFail();
        expect($mark->code->code)->toBe('A')->and($mark->reason)->toBe('Sick');
    });
});

it('stops a teacher without amend from changing a submitted register', function () {
    ['school' => $school, 'sectionOne' => $section, 'teacher' => $teacher, 'a' => $a] = s1AttendanceFixture();
    $day = Carbon::today()->toDateString();
    $this->actingAs($teacher)->withSession(['school_id' => $school->id])->get("/sis/attendance/register/{$section->id}/{$day}");
    $register = inSchool($school, fn () => AttendanceRegister::where('section_id', $section->id)->firstOrFail());
    $this->actingAs($teacher)->withSession(['school_id' => $school->id])
        ->post("/sis/attendance/registers/{$register->id}/submit", ['changes' => [['student_id' => $a->id, 'code' => 'L', 'minutes' => 5]]])
        ->assertRedirect();

    $this->actingAs($teacher)->withSession(['school_id' => $school->id])
        ->post("/sis/attendance/registers/{$register->id}/submit", ['changes' => [['student_id' => $a->id, 'code' => 'A']]])
        ->assertForbidden();
    $this->actingAs($teacher)->withSession(['school_id' => $school->id])
        ->put("/sis/attendance/registers/{$register->id}/marks", ['changes' => [['student_id' => $a->id, 'code' => 'A']]])
        ->assertForbidden();

    inSchool($school, function () use ($register, $a) {
        expect(AttendanceMark::where('register_id', $register->id)->where('student_id', $a->id)->first()->code->code)->toBe('L');
    });
});

it('lets someone with amend change a submitted mark, and keeps the history in the audit log', function () {
    ['school' => $school, 'sectionOne' => $section, 'teacher' => $teacher, 'a' => $a] = s1AttendanceFixture();
    $day = Carbon::today()->toDateString();
    $this->actingAs($teacher)->withSession(['school_id' => $school->id])->get("/sis/attendance/register/{$section->id}/{$day}");
    $register = inSchool($school, fn () => AttendanceRegister::where('section_id', $section->id)->firstOrFail());
    $this->actingAs($teacher)->withSession(['school_id' => $school->id])
        ->post("/sis/attendance/registers/{$register->id}/submit", ['changes' => [['student_id' => $a->id, 'code' => 'A', 'reason' => 'Sick']]]);

    $homeroom = staffIn($school, 'Registrar', 'hr@alpha.test');
    $this->actingAs($homeroom)->withSession(['school_id' => $school->id])
        ->put("/sis/attendance/registers/{$register->id}/marks", ['changes' => [['student_id' => $a->id, 'code' => 'E', 'reason' => 'Doctor note']]])
        ->assertRedirect();

    inSchool($school, function () use ($register, $a, $school) {
        expect(AttendanceMark::where('register_id', $register->id)->where('student_id', $a->id)->first()->code->code)->toBe('E');
        $log = AuditLog::withoutGlobalScopes()->where('action', 'attendance.amend')->where('school_id', $school->id)->first();
        expect($log)->not->toBeNull()
            ->and($log->before)->toBe(['marks' => [$a->id => 'A']])
            ->and($log->after)->toBe(['marks' => [$a->id => 'E']]);
    });
});

it('keeps a teacher to their own sections on the attendance list', function () {
    ['school' => $school, 'teacher' => $teacher, 'sectionOne' => $one, 'sectionTwo' => $two] = s1AttendanceFixture();
    $this->actingAs($teacher)->withSession(['school_id' => $school->id])->get('/sis/attendance')->assertOk()
        ->assertInertia(fn ($page) => $page->has('rows', 1)->where('rows.0.sectionId', $one->id));
});
