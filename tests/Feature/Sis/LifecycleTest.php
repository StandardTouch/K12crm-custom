<?php

require_once __DIR__.'/../../Support/SisLaneEHelpers.php';

use App\Models\Alumnus;
use App\Models\Sis\Enrollment;
use App\Models\Sis\LifecycleEvent;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\SyncEvent;
use App\Models\Student;
use App\Models\ReenrolmentRecord;
use App\Services\Sis\Lifecycle;
use App\Services\Sis\SisRuleException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

it('promotes a student: closes the old enrolment and placement, opens the new one, keeps history', function () {
    $e = eSchool('lcpromote');
    [$family] = s1Family($e['school'], 'Hadi', '0508000001');
    $child = s1Child($e['school'], $family, 'Ali', 'Hadi');
    $old = eEnrol($e['school'], $e['from'], $child, $e['campus']->id, $e['grade3']->id);
    $section3 = s1Section($e['school'], $e['from'], 'A', $e['campus']->id, $e['grade3']->id);
    $section4 = s1Section($e['school'], $e['to'], 'A', $e['campus']->id, $e['grade4']->id);
    inSchool($e['school'], fn () => SectionPlacement::create([
        'school_id' => $e['school']->id, 'enrollment_id' => $old->id, 'student_id' => $child->id,
        'section_id' => $section3->id, 'starts_on' => '2026-09-01',
    ]));

    $event = inSchool($e['school'], fn () => Lifecycle::apply($child, 'promote', [
        'effective_on' => '2027-09-01', 'academic_year_id' => $e['to']->id, 'campus_id' => $e['campus']->id,
        'grade_id' => $e['grade4']->id, 'section_id' => $section4->id,
    ]));

    inSchool($e['school'], function () use ($old, $child, $event, $e, $section4) {
        expect(Enrollment::count())->toBe(2)
            ->and(Enrollment::find($old->id)->status)->toBe('completed')
            ->and(Enrollment::find($old->id)->ends_on->toDateString())->toBe('2027-08-31')
            ->and(SectionPlacement::where('enrollment_id', $old->id)->first()->ends_on->toDateString())->toBe('2027-08-31')
            ->and(Student::find($child->id)->sis_status)->toBe('active')
            ->and(Enrollment::where('student_id', $child->id)->where('status', 'active')->first()->grade_id)->toBe($e['grade4']->id)
            ->and(SectionPlacement::where('section_id', $section4->id)->count())->toBe(1)
            ->and(LifecycleEvent::count())->toBe(1)
            ->and($event->type)->toBe('promote')
            ->and(SyncEvent::where('action', 'lifecycle_promote')->count())->toBe(1)
            ->and(\App\Models\Sis\AuditLog::where('action', 'lifecycle.promote')->count())->toBe(1);
    });
});

it('does not duplicate the new enrolment when the same step is run again', function () {
    $e = eSchool('lcrerun');
    [$family] = s1Family($e['school'], 'Rami', '0508000002');
    $child = s1Child($e['school'], $family, 'Sara', 'Rami');
    eEnrol($e['school'], $e['from'], $child, $e['campus']->id, $e['grade3']->id);

    $data = ['effective_on' => '2027-09-01', 'academic_year_id' => $e['to']->id, 'campus_id' => $e['campus']->id, 'grade_id' => $e['grade4']->id];
    inSchool($e['school'], function () use ($child, $data) {
        Lifecycle::apply($child, 'promote', $data);
        expect(fn () => Lifecycle::apply($child, 'promote', $data))->toThrow(SisRuleException::class);
        expect(Enrollment::where('student_id', $child->id)->where('status', 'active')->count())->toBe(1);
    });
});

it('withdraws a student, updates next year re-enrolment to not returning, and needs the lifecycle permission', function () {
    $e = eSchool('lcwithdraw');
    [$family] = s1Family($e['school'], 'Nour', '0508000003');
    $child = s1Child($e['school'], $family, 'Lama', 'Nour');
    eEnrol($e['school'], $e['from'], $child, $e['campus']->id, $e['grade3']->id);
    $renewal = eRenewal($e['school'], $child, 'Confirmed');

    $registrar = staffIn($e['school'], 'Registrar');
    $teacher = staffIn($e['school'], 'Teacher');

    $this->actingAs($teacher)->withSession(['school_id' => $e['school']->id])
        ->post("/sis/lifecycle/{$child->id}", ['type' => 'withdraw', 'effective_on' => '2027-01-15'])
        ->assertForbidden();

    $this->actingAs($registrar)->withSession(['school_id' => $e['school']->id])
        ->post("/sis/lifecycle/{$child->id}", ['type' => 'withdraw', 'effective_on' => '2027-01-15', 'reason' => 'Moving abroad'])
        ->assertRedirect();

    inSchool($e['school'], function () use ($child, $renewal) {
        expect(Enrollment::where('student_id', $child->id)->first()->status)->toBe('withdrawn')
            ->and(Student::find($child->id)->sis_status)->toBe('withdrawn')
            ->and(LifecycleEvent::first()->reason)->toBe('Moving abroad')
            ->and(ReenrolmentRecord::find($renewal->id)->status)->toBe('Not returning')
            ->and(ReenrolmentRecord::find($renewal->id)->reason)->toBe('Moving abroad');
    });
});

it('graduates a student and creates the alumnus record with the opt-in', function () {
    $e = eSchool('lcgrad');
    [$family] = s1Family($e['school'], 'Yara', '0508000004');
    $child = s1Child($e['school'], $family, 'Hind', 'Yara');
    eEnrol($e['school'], $e['from'], $child, $e['campus']->id, $e['grade3']->id);

    inSchool($e['school'], function () use ($child, $family) {
        Lifecycle::apply($child, 'graduate', ['effective_on' => '2027-06-30', 'contact_consent' => true]);
        $alumnus = Alumnus::where('family_id', $family->id)->first();
        expect($alumnus)->not->toBeNull()
            ->and($alumnus->leaving_year)->toBe(2027)
            ->and($alumnus->contact_consent)->toBeTrue()
            ->and(Student::find($child->id)->sis_status)->toBe('graduated');
    });
});

it('refuses archive while enrolled, archives after withdrawal, and reactivates into a new enrolment', function () {
    $e = eSchool('lcarchive');
    [$family] = s1Family($e['school'], 'Omar', '0508000005');
    $child = s1Child($e['school'], $family, 'Zain', 'Omar');
    eEnrol($e['school'], $e['from'], $child, $e['campus']->id, $e['grade3']->id);

    inSchool($e['school'], function () use ($child, $e) {
        expect(fn () => Lifecycle::apply($child, 'archive', ['effective_on' => '2027-01-01']))->toThrow(SisRuleException::class);
        Lifecycle::apply($child, 'withdraw', ['effective_on' => '2027-01-15']);
        Lifecycle::apply($child, 'archive', ['effective_on' => '2027-01-15']);
        expect(Student::find($child->id)->sis_status)->toBe('archived');
        Lifecycle::apply($child, 'reactivate', [
            'effective_on' => '2027-09-01', 'academic_year_id' => $e['to']->id, 'campus_id' => $e['campus']->id, 'grade_id' => $e['grade4']->id,
        ]);
        expect(Student::find($child->id)->sis_status)->toBe('active')
            ->and(Enrollment::where('student_id', $child->id)->where('status', 'active')->count())->toBe(1)
            ->and(Enrollment::where('student_id', $child->id)->count())->toBe(2);
    });
});

it('does nothing when SIS is off for the school', function () {
    $e = eSchool('lcoff', false);
    [$family] = s1Family($e['school'], 'Dana', '0508000006');
    $child = s1Child($e['school'], $family, 'Mona', 'Dana');

    inSchool($e['school'], fn () => expect(fn () => Lifecycle::apply($child, 'graduate', ['effective_on' => '2027-06-30']))
        ->toThrow(NotFoundHttpException::class));
});
