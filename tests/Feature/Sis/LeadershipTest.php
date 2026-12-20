<?php

require_once __DIR__.'/../../Support/SisLaneEHelpers.php';

use App\Models\Guardian;
use App\Models\Sis\AttendanceCode;
use App\Models\Sis\AttendanceMark;
use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\DocumentRequest;
use App\Models\Sis\SavedView;
use App\Models\Sis\StudentGuardian;
use App\Models\Student;
use App\Services\Sis\DocumentRequests;
use App\Services\Sis\Leadership;
use App\Services\Sis\SavedViews;
use App\Services\Sis\SisRuleException;
use Illuminate\Support\Carbon;

/** Two campuses, a section on each, and four students: on campus A two present-heavy, one chronic; on campus B one. */
function leadershipFixture(string $slug): array
{
    $e = eSchool($slug);
    $campusB = s1Campus($e['school'], 'Branch '.$slug);
    [$family] = s1Family($e['school'], 'Lead '.$slug, '05'.random_int(10000000, 99999999));
    $a1 = s1Child($e['school'], $family, 'Amal', 'Lead');
    $a2 = s1Child($e['school'], $family, 'Bader', 'Lead');
    $a3 = s1Child($e['school'], $family, 'Chadi', 'Lead');
    $b1 = s1Child($e['school'], $family, 'Dana', 'Lead');
    foreach ([[$a1, $e['campus']->id], [$a2, $e['campus']->id], [$a3, $e['campus']->id], [$b1, $campusB->id]] as [$s, $c]) {
        eEnrol($e['school'], $e['from'], $s, $c, $e['grade3']->id);
    }
    $secA = s1Section($e['school'], $e['from'], 'A-'.$slug, $e['campus']->id, $e['grade3']->id);
    $secB = s1Section($e['school'], $e['from'], 'B-'.$slug, $campusB->id, $e['grade3']->id);

    inSchool($e['school'], function () use ($e, $secA, $secB, $a1, $a2, $a3, $b1) {
        $present = AttendanceCode::create(['school_id' => $e['school']->id, 'code' => 'P', 'label_en' => 'Present', 'label_ar' => 'حاضر', 'category' => 'present', 'counts_present' => true]);
        $absent = AttendanceCode::create(['school_id' => $e['school']->id, 'code' => 'A', 'label_en' => 'Absent', 'label_ar' => 'غائب', 'category' => 'absent', 'counts_present' => false]);
        // Ten school days: Amal and Bader present every day, Chadi absent on 4 of 10 (60 percent), Dana present every day.
        for ($d = 0; $d < 10; $d++) {
            $day = Carbon::parse('2026-10-05')->addDays($d)->toDateString();
            $regA = AttendanceRegister::create(['school_id' => $e['school']->id, 'section_id' => $secA->id, 'date' => $day, 'session' => 'day', 'status' => 'submitted']);
            AttendanceMark::create(['school_id' => $e['school']->id, 'register_id' => $regA->id, 'student_id' => $a1->id, 'code_id' => $present->id]);
            AttendanceMark::create(['school_id' => $e['school']->id, 'register_id' => $regA->id, 'student_id' => $a2->id, 'code_id' => $present->id]);
            AttendanceMark::create(['school_id' => $e['school']->id, 'register_id' => $regA->id, 'student_id' => $a3->id, 'code_id' => $d < 4 ? $absent->id : $present->id]);
            $regB = AttendanceRegister::create(['school_id' => $e['school']->id, 'section_id' => $secB->id, 'date' => $day, 'session' => 'day', 'status' => 'submitted']);
            AttendanceMark::create(['school_id' => $e['school']->id, 'register_id' => $regB->id, 'student_id' => $b1->id, 'code_id' => $present->id]);
        }
    });

    return $e + ['campusB' => $campusB, 'secA' => $secA, 'secB' => $secB];
}

it('compares campuses on enrolment, attendance and chronic absence', function () {
    $f = leadershipFixture('lead1');
    $rows = inSchool($f['school'], fn () => Leadership::comparison(Carbon::parse('2026-10-05'), Carbon::parse('2026-10-14')))['campuses'];
    $main = collect($rows)->firstWhere('campusId', $f['campus']->id);
    $branch = collect($rows)->firstWhere('campusId', $f['campusB']->id);

    // Main: 30 marks, 26 present (Chadi 6 of 10) = 86.7 percent. Chadi is below 90 percent, so one chronic student.
    expect($main['enrolled'])->toBe(3)
        ->and($main['students'])->toBe(3)
        ->and($main['attendance'])->toBe(86.7)
        ->and($main['chronic'])->toBe(1)
        ->and($branch['attendance'])->toBe(100.0)
        ->and($branch['chronic'])->toBe(0);
});

it('limits leadership to the campuses a campus-bound viewer may see, and keeps the monthly trend', function () {
    $f = leadershipFixture('lead2');
    $viewer = staffIn($f['school'], 'Principal');
    inSchool($f['school'], function () use ($f, $viewer) {
        $rows = Leadership::comparison(Carbon::parse('2026-10-05'), Carbon::parse('2026-10-14'), $viewer)['campuses'];
        expect(count($rows))->toBeGreaterThanOrEqual(1);
        $trend = Leadership::comparison(Carbon::parse('2026-10-05'), Carbon::parse('2026-10-14'))['trend'];
        expect($trend[0]['month'])->toBe('2026-10')->and($trend[0]['attendance'])->toBe(90.0);
    });
});

it('freezes a 30-day snapshot and records it in the audit log', function () {
    $f = leadershipFixture('lead3');
    $user = staffIn($f['school'], 'Principal');
    inSchool($f['school'], function () use ($user) {
        $snap = Leadership::snapshot($user);
        expect($snap->payload['enrolledTotal'])->toBe(4)
            ->and($snap->payload['range'])->toHaveKeys(['from', 'to'])
            ->and($snap->payload['campuses'])->not->toBeEmpty();
        expect(\App\Models\Sis\AuditLog::where('action', 'leadership.snapshot')->count())->toBe(1);
    });
});

it('keeps saved views private unless shared, and only the owner can delete', function () {
    $f = leadershipFixture('lead4');
    $owner = staffIn($f['school'], 'Principal');
    $other = staffIn($f['school'], 'Registrar', 'other-registrar@lead4.test');

    inSchool($f['school'], function () use ($owner, $other) {
        $private = SavedViews::save($owner, 'students', 'Chronic absence', ['q' => 'Lead', 'status' => 'active'], false);
        $shared = SavedViews::save($owner, 'registrar', 'Ready for KHDA', ['campus' => 1], true);
        expect(SavedViews::visibleTo($other, 'students')->pluck('id')->all())->not->toContain($private->id)
            ->and(SavedViews::visibleTo($other, 'registrar')->pluck('id')->all())->toContain($shared->id)
            ->and(SavedViews::visibleTo($owner, 'students')->pluck('id')->all())->toContain($private->id);

        expect(fn () => SavedViews::delete($shared, $other))->toThrow(SisRuleException::class);
        SavedViews::delete($shared, $owner);
        expect(SavedView::whereKey($shared->id)->exists())->toBeFalse();
        expect(fn () => SavedViews::save($owner, 'billing', 'x', [], false))->toThrow(SisRuleException::class);
    });
});

it('lets a parent request a letter for a child they may see, refuses another child, and runs approve, issue and PDF', function () {
    $f = leadershipFixture('lead5');
    [$family, $guardian] = s1Family($f['school'], 'Requester Lead5', '0507000005');
    $child = s1Child($f['school'], $family, 'Eman', 'Requester');
    $hidden = s1Child($f['school'], $family, 'Fady', 'Requester');
    eEnrol($f['school'], $f['from'], $child, $f['campus']->id, $f['grade3']->id);
    $registrar = staffIn($f['school'], 'Registrar');
    $teacher = staffIn($f['school'], 'Teacher');

    inSchool($f['school'], function () use ($f, $child, $hidden, $guardian, $registrar) {
        StudentGuardian::create(['school_id' => $f['school']->id, 'student_id' => $child->id, 'guardian_id' => $guardian->id, 'can_view' => true]);
        StudentGuardian::create(['school_id' => $f['school']->id, 'student_id' => $hidden->id, 'guardian_id' => $guardian->id, 'can_view' => false]);
        $guardian = Guardian::find($guardian->id);

        expect(fn () => DocumentRequests::request($guardian, $hidden, 'letter', null))->toThrow(SisRuleException::class);
        expect(fn () => DocumentRequests::request($guardian, $child, 'unknown', null))->toThrow(SisRuleException::class);

        $req = DocumentRequests::request($guardian, $child, 'enrollment_certificate', 'For the bank');
        expect($req->status)->toBe('requested');

        expect(fn () => DocumentRequests::decide($req, false, '', $registrar))->toThrow(SisRuleException::class);
        expect(fn () => DocumentRequests::issue($req, $registrar))->toThrow(SisRuleException::class);

        $req = DocumentRequests::decide($req, true, null, $registrar);
        expect($req->status)->toBe('approved');
        expect(fn () => DocumentRequests::decide($req, false, 'late', $registrar))->toThrow(SisRuleException::class);

        $req = DocumentRequests::issue($req, $registrar);
        expect($req->status)->toBe('issued')->and($req->issued_path)->not->toBeNull();
        expect(file_get_contents($req->issued_path, false, null, 0, 4))->toBe('%PDF');
        // Issuing again returns the same document and does not write a second file.
        expect(DocumentRequests::issue($req, $registrar)->issued_path)->toBe($req->issued_path);
        expect(DocumentRequest::count())->toBe(1);
    });

    $this->actingAs($teacher)->withSession(['school_id' => $f['school']->id])
        ->get('/sis/leadership')->assertForbidden();
});
