<?php

require_once __DIR__.'/../../Support/SisLaneEHelpers.php';

use App\Models\Sis\AttendanceCode;
use App\Models\Sis\AttendanceMark;
use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\AuditLog;
use App\Models\Sis\AuthorityProfile;
use App\Models\Sis\AuthoritySubmission;
use App\Models\Sis\Enrollment;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\AuthoritySubmissions;
use App\Services\Sis\Registrar;
use App\Services\Sis\SisRuleException;
use Illuminate\Support\Carbon;

/** Two children on the register: one complete for KHDA, one with no nationality or date of birth. */
function registrarFixture(string $slug): array
{
    $e = eSchool($slug);
    [$family] = s1Family($e['school'], 'Fares '.$slug, '05'.random_int(10000000, 99999999));
    $full = s1Child($e['school'], $family, 'Hala', 'Fares', '2018-03-01', '784199912345678');
    $partial = s1Child($e['school'], $family, 'Ibrahim', 'Fares', '2018-04-01', '784199900000001');
    inSchool($e['school'], function () use ($full, $partial) {
        Student::whereKey($full->id)->update(['nationality' => 'AE', 'student_no' => 'RG-1']);
        Student::whereKey($partial->id)->update(['student_no' => 'RG-2']);
    });
    $full->refresh();
    $partial->refresh();
    $enFull = eEnrol($e['school'], $e['from'], $full, $e['campus']->id, $e['grade3']->id);
    $enPartial = eEnrol($e['school'], $e['from'], $partial, $e['campus']->id, $e['grade3']->id);
    inSchool($e['school'], fn () => AuthorityProfile::create([
        'school_id' => $e['school']->id, 'campus_id' => $e['campus']->id, 'country' => 'AE', 'authority' => 'khda',
        'effective_from' => '2026-01-01', 'is_active' => true,
    ]));

    return $e + ['full' => $full, 'partial' => $partial, 'enFull' => $enFull, 'enPartial' => $enPartial];
}

it('lists the register on a date by campus and grade, and keeps leavers out after their end date', function () {
    $r = registrarFixture('regreg');
    inSchool($r['school'], function () use ($r) {
        $reg = Registrar::register(Carbon::parse('2026-10-01'));
        expect($reg['total'])->toBe(2)
            ->and($reg['byCampus'])->toBe(['Main' => 2]);

        $r['enPartial']->forceFill(['status' => 'withdrawn', 'ends_on' => '2026-11-30'])->save();
        expect(Registrar::register(Carbon::parse('2026-10-01'))['total'])->toBe(2)
            ->and(Registrar::register(Carbon::parse('2027-01-10'))['total'])->toBe(1);
    });
});

it('summarises attendance from the marks over a range, per student', function () {
    $r = registrarFixture('regatt');
    inSchool($r['school'], function () use ($r) {
        $present = AttendanceCode::create(['school_id' => $r['school']->id, 'code' => 'P', 'label_en' => 'Present', 'label_ar' => 'حاضر', 'category' => 'present', 'counts_present' => true]);
        $absent = AttendanceCode::create(['school_id' => $r['school']->id, 'code' => 'A', 'label_en' => 'Absent', 'label_ar' => 'غائب', 'category' => 'absent', 'counts_present' => false]);
        $days = ['2026-10-05', '2026-10-06'];
        foreach ($days as $i => $day) {
            $reg = AttendanceRegister::create(['school_id' => $r['school']->id, 'date' => $day, 'session' => 'day', 'status' => 'submitted']);
            AttendanceMark::create(['school_id' => $r['school']->id, 'register_id' => $reg->id, 'student_id' => $r['full']->id, 'code_id' => $present->id]);
            AttendanceMark::create(['school_id' => $r['school']->id, 'register_id' => $reg->id, 'student_id' => $r['partial']->id, 'code_id' => $i === 0 ? $absent->id : $present->id]);
        }

        $rows = Registrar::attendance(Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31'), 'student');
        $byNo = collect($rows)->keyBy('studentNo');
        expect($byNo['RG-1']['percent'])->toBe(100.0)
            ->and($byNo['RG-2']['absent'])->toBe(1)
            ->and($byNo['RG-2']['percent'])->toBe(50.0);
    });
});

it('lists students who lack a field the campus authority asks for', function () {
    $r = registrarFixture('regchk');
    inSchool($r['school'], function () use ($r) {
        $checks = Registrar::requiredFieldChecks($r['campus']->id);
        expect($checks['authority'])->toBe('khda')
            ->and($checks['students'])->toHaveCount(1)
            ->and($checks['students'][0]['studentNo'])->toBe('RG-2')
            ->and($checks['students'][0]['missing'])->toContain('nationality');
    });
});

it('makes an authority file with only complete students, records the outcome on the enrolment, and reconciles a rejection', function () {
    $r = registrarFixture('regauth');
    $registrar = staffIn($r['school'], 'Registrar');

    inSchool($r['school'], function () use ($r, $registrar) {
        $result = AuthoritySubmissions::generate('khda', $r['campus']->id, null, null);
        $sub = $result['submission'];
        expect($sub->row_count)->toBe(1)
            ->and($result['skipped'])->toBe(1)
            ->and($sub->format_version)->toBe('unverified')
            ->and(is_file($sub->file_path))->toBeTrue();
        expect(file_get_contents($sub->file_path))->toContain('student no');

        AuthoritySubmissions::recordOutcome($sub, 'rejected', 'KHDA-77', 'Transfer certificate missing', 'Emirates ID mismatch', null);
        $en = Enrollment::find($r['enFull']->id);
        expect($en->authority_status)->toBe('rejected')->and($en->authority_ref)->toBe('KHDA-77')
            ->and($en->status)->toBe('active');

        AuthoritySubmissions::reconcile(AuthoritySubmission::find($sub->id), 'Certificate uploaded and corrected ID sent', $registrar);
        expect(AuthoritySubmission::find($sub->id)->reconciliation_note)->toContain('Certificate');
        @unlink($sub->file_path);
    });
});

it('exports need the permission and a reason, and every export is logged with that reason', function () {
    $r = registrarFixture('regexp');
    $registrar = staffIn($r['school'], 'Registrar');
    $teacher = staffIn($r['school'], 'Teacher');

    $this->actingAs($teacher)->withSession(['school_id' => $r['school']->id])
        ->get('/sis/registrar/export?type=register&reason=testing')->assertForbidden();
    $this->actingAs($registrar)->withSession(['school_id' => $r['school']->id])
        ->get('/sis/registrar/export?type=register&reason=')->assertSessionHasErrors('reason');

    $this->actingAs($registrar)->withSession(['school_id' => $r['school']->id])
        ->get('/sis/registrar/export?type=register&reason=Ministry%20inspection%20pack')
        ->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    inSchool($r['school'], function () {
        $log = AuditLog::where('action', 'export.registrar.register')->first();
        expect($log)->not->toBeNull()->and($log->reason)->toBe('Ministry inspection pack');
    });

    $this->actingAs($registrar)->withSession(['school_id' => $r['school']->id])->get('/sis/registrar?tab=authority')->assertOk();
});

it('refuses reconciliation of a file that was not rejected', function () {
    $r = registrarFixture('regnoreco');
    $registrar = staffIn($r['school'], 'Registrar');
    inSchool($r['school'], function () use ($r, $registrar) {
        $sub = AuthoritySubmissions::generate('khda', $r['campus']->id, null, null)['submission'];
        expect(fn () => AuthoritySubmissions::reconcile($sub, 'nothing wrong', $registrar))->toThrow(SisRuleException::class);
        @unlink($sub->file_path);
    });
});
