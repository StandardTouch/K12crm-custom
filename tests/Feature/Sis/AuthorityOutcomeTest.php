<?php

require_once __DIR__.'/../../Support/SisLaneEHelpers.php';

use App\Models\Sis\AuthorityProfile;
use App\Models\Sis\AuthoritySubmission;
use App\Models\Sis\Enrollment;
use App\Models\Sis\AuditLog;
use App\Services\Sis\AuthoritySubmissions;
use App\Models\Student;

it('flags only the rejected student numbers, and needs a reason', function () {
    $e = eSchool('aoutcome');
    $registrar = staffIn($e['school'], 'Registrar');
    [$family] = s1Family($e['school'], 'Ao', '0501010101');
    $enrolments = [];
    foreach (['AO-1', 'AO-2'] as $no) {
        $student = s1Child($e['school'], $family, 'Kid'.$no, 'Ao', '2018-03-01', '78419991234567'.substr($no, -1));
        inSchool($e['school'], fn () => Student::whereKey($student->id)->update(['nationality' => 'AE', 'student_no' => $no]));
        $enrolments[$no] = eEnrol($e['school'], $e['from'], $student->fresh(), $e['campus']->id, $e['grade3']->id);
    }
    $sub = inSchool($e['school'], function () use ($e) {
        AuthorityProfile::create(['school_id' => $e['school']->id, 'campus_id' => $e['campus']->id, 'country' => 'AE', 'authority' => 'khda', 'effective_from' => '2026-01-01', 'is_active' => true]);

        return AuthoritySubmissions::generate('khda', $e['campus']->id, null, null)['submission'];
    });
    $patch = fn (array $data) => test()->actingAs($registrar, 'web')->withSession(['school_id' => $e['school']->id])->patch("/sis/registrar/authority/{$sub->id}", $data);

    $patch(['status' => 'rejected'])->assertSessionHasErrors('discrepancy');
    $patch(['status' => 'rejected', 'discrepancy' => 'ID mismatch', 'rejected_numbers' => 'NOPE'])->assertSessionHasErrors('authority');
    $patch(['status' => 'rejected', 'discrepancy' => 'ID mismatch', 'rejected_numbers' => 'AO-1, NOPE'])->assertSessionHas('success');

    inSchool($e['school'], function () use ($enrolments) {
        expect(Enrollment::find($enrolments['AO-1']->id)->authority_status)->toBe('rejected')
            ->and(Enrollment::find($enrolments['AO-2']->id)->authority_status)->toBe('accepted')
            ->and(AuditLog::where('action', 'like', 'authority%')->count())->toBeGreaterThan(0);
        @unlink(AuthoritySubmission::first()->file_path);
    });

    $other = eSchool('aoother');
    test()->actingAs(staffIn($other['school'], 'Registrar', 'r@ao.test'), 'web')->withSession(['school_id' => $other['school']->id])
        ->patch("/sis/registrar/authority/{$sub->id}", ['status' => 'accepted'])->assertNotFound();
});
