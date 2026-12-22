<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Application;
use App\Models\Sis\Enrollment;
use App\Models\Sis\Handoff;
use App\Models\Sis\ReconciliationItem;
use App\Models\Sis\StudentGuardian;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\Handoffs;
use App\Services\Sis\SyncEvents;
use App\Models\Sis\SyncEvent;
use App\Support\Access;

it('queues one handoff when an application is enrolled with SIS on, and a second queue or approve changes nothing', function () {
    $school = s1School('alpha', true);
    s1Year($school);
    [$family] = s1Family($school, 'Khalid', '0501111111');
    $child = s1Child($school, $family, 'Omar', 'Khalid');
    $app = s1Application($school, $child);

    s1Enrol($school, $app);

    inSchool($school, function () use ($app, $child) {
        expect(Handoff::count())->toBe(1);
        $handoff = Handoffs::queue($app);
        expect(Handoff::count())->toBe(1)->and($handoff->status)->toBe('waiting');

        Handoffs::approve($handoff->fresh());
        Handoffs::approve(Handoff::first());
        Handoffs::queueExisting();

        $student = Student::find($child->id);
        expect($student->student_no)->toMatch('/^AS\d{2}\d{5}$/')
            ->and(Enrollment::count())->toBe(1)
            ->and(Enrollment::first()->source)->toBe('crm')
            ->and(Enrollment::first()->application_id)->toBe($app->id)
            ->and(Handoff::first()->status)->toBe('done')
            ->and(Application::find($app->id)->sis_enrollment_id)->toBe(Enrollment::first()->id)
            ->and(SyncEvent::where('action', 'enrollment_created')->count())->toBe(1);
    });
});

it('creates no handoff rows when SIS is off, and the enrolment still happens as before', function () {
    $school = s1School('bravo', false);
    [$family] = s1Family($school, 'Hassan', '0502222222');
    $child = s1Child($school, $family, 'Lina', 'Hassan');
    $app = s1Application($school, $child);

    $moved = s1Enrol($school, $app);

    expect($moved->stage)->toBe('Enrolled');
    inSchool($school, function () {
        expect(Handoff::count())->toBe(0)->and(Enrollment::count())->toBe(0);
    });
});

it('sends a same name and birth date in another family to review, and create_new finishes it', function () {
    $school = s1School('alpha', true);
    s1Year($school);
    $admin = staffIn($school, 'School administrator');
    [$familyA] = s1Family($school, 'Saeed', '0503333333');
    s1Child($school, $familyA, 'Yusuf', 'Saeed', '2018-05-04');

    [$familyB] = s1Family($school, 'Nasser', '0504444444');
    $twin = s1Child($school, $familyB, 'Yusuf', 'Saeed', '2018-05-04');
    $app = s1Application($school, $twin);
    s1Enrol($school, $app);

    $handoff = inSchool($school, fn () => Handoffs::approve(Handoff::first(), $admin));

    inSchool($school, function () use ($handoff, $admin) {
        expect($handoff->status)->toBe('review')
            ->and(Enrollment::count())->toBe(0);
        $item = ReconciliationItem::where('handoff_id', $handoff->id)->first();
        expect($item->kind)->toBe('student_match')->and($item->status)->toBe('open')
            ->and($item->candidates)->toHaveCount(1);

        // Hold keeps it in review and does not touch other items.
        Handoffs::resolve($item, 'hold', null, $admin, 'Checking with the family');
        expect(Handoff::find($handoff->id)->status)->toBe('review');

        Handoffs::resolve(ReconciliationItem::find($item->id), 'create_new', null, $admin, 'Different family, checked birth certificate');
        expect(Handoff::find($handoff->id)->status)->toBe('done')
            ->and(Enrollment::count())->toBe(1)
            ->and(ReconciliationItem::find($item->id)->status)->toBe('resolved')
            ->and(ReconciliationItem::find($item->id)->resolution)->toBe('create_new');
    });
});

it('never merges two children who share a guardian phone', function () {
    $school = s1School('alpha', true);
    s1Year($school);
    [$family] = s1Family($school, 'Rashid', '0505555555');
    $first = s1Child($school, $family, 'Adam', 'Rashid', '2016-02-10');
    $second = s1Child($school, $family, 'Sara', 'Rashid', '2019-08-21');

    foreach ([$first, $second] as $child) {
        s1Enrol($school, s1Application($school, $child));
    }

    inSchool($school, function () use ($first, $second) {
        Handoff::where('status', 'waiting')->get()->each(fn (Handoff $h) => Handoffs::approve($h));
        expect(Handoff::where('status', 'done')->count())->toBe(2)
            ->and(Student::count())->toBe(2)
            ->and(Enrollment::count())->toBe(2)
            ->and(Student::find($first->id)->student_no)->not->toBe(Student::find($second->id)->student_no);

        // Both children are linked to the one guardian, each on their own row.
        expect(StudentGuardian::where('student_id', $first->id)->count())->toBe(1)
            ->and(StudentGuardian::where('student_id', $second->id)->count())->toBe(1);
    });
});

it('refuses to link a handoff to a sibling and keeps the child separate', function () {
    $school = s1School('alpha', true);
    s1Year($school);
    $admin = staffIn($school, 'School administrator');
    [$family] = s1Family($school, 'Ali', '0506666666');
    $older = s1Child($school, $family, 'Ali', 'Older', '2014-01-01');
    $younger = s1Child($school, $family, 'Ali', 'Younger', '2018-01-01');
    $app = s1Application($school, $younger);
    s1Enrol($school, $app);
    $handoff = inSchool($school, fn () => Handoffs::queue($app));
    inSchool($school, function () use ($handoff, $older, $admin) {
        $item = ReconciliationItem::create(['school_id' => $handoff->school_id, 'handoff_id' => $handoff->id, 'kind' => 'student_match', 'candidates' => [['student_id' => $older->id]], 'status' => 'open']);
        expect(fn () => Handoffs::resolve($item, 'link', $older->id, $admin))
            ->toThrow(\App\Services\Sis\SisRuleException::class);
        expect(Enrollment::count())->toBe(0);
    });
});

it('records a failed handoff with the error, and retry gives one result', function () {
    $school = s1School('alpha', true);
    // No active year yet, so approval must fail rather than create anything.
    [$family] = s1Family($school, 'Maya', '0507777777');
    $child = s1Child($school, $family, 'Maya', 'Noor');
    s1Enrol($school, s1Application($school, $child));

    inSchool($school, function () {
        $handoff = Handoff::first();
        $handoff = Handoffs::approve($handoff);
        expect($handoff->status)->toBe('failed')
            ->and($handoff->error)->toContain('There is no academic year 2026-2027')
            ->and($handoff->attempts)->toBe(1)
            ->and(Enrollment::count())->toBe(0);
    });

    s1Year($school);
    inSchool($school, function () {
        $handoff = Handoffs::approve(Handoff::first());
        expect($handoff->status)->toBe('done')->and(Enrollment::count())->toBe(1);
    });
});

it('lets only a registrar approve handoffs, and shows the queue to the registrar', function () {
    $school = s1School('alpha', true);
    s1Year($school);
    [$family] = s1Family($school, 'Layla', '0508888888');
    s1Enrol($school, s1Application($school, s1Child($school, $family, 'Layla', 'Ahmad')));
    $handoffId = inSchool($school, fn () => Handoff::first()->id);

    $teacher = staffIn($school, 'Teacher');
    $registrar = staffIn($school, 'Registrar', 'registrar@alpha.test');

    $this->actingAs($teacher)->withSession(['school_id' => $school->id])->get('/sis/handoff')->assertForbidden();
    $this->actingAs($teacher)->withSession(['school_id' => $school->id])->post("/sis/handoff/{$handoffId}/approve")->assertForbidden();
    $this->actingAs($registrar)->withSession(['school_id' => $school->id])->get('/sis/handoff')->assertOk();
    $this->actingAs($registrar)->withSession(['school_id' => $school->id])->post("/sis/handoff/{$handoffId}/approve")->assertRedirect();

    inSchool($school, fn () => expect(Handoff::find($handoffId)->status)->toBe('done'));
});

it('shows the In SIS line on the application only when SIS is on', function () {
    $on = s1School('alpha', true);
    $off = s1School('bravo', false);
    s1Year($on);
    [$familyOn] = s1Family($on, 'Hana', '0509999991');
    $appOn = s1Application($on, s1Child($on, $familyOn, 'Hana', 'Saleh'));
    s1Enrol($on, $appOn);
    $staffOn = staffIn($on, 'School administrator');
    $this->actingAs($staffOn)->withSession(['school_id' => $on->id])
        ->get('/applications/'.$appOn->id)->assertOk()
        ->assertInertia(fn ($page) => $page->where('sis.status', 'waiting'));

    [$familyOff] = s1Family($off, 'Hana', '0509999992');
    $appOff = s1Application($off, s1Child($off, $familyOff, 'Hana', 'Saleh'));
    s1Enrol($off, $appOff);
    $staffOff = staffIn($off, 'School administrator');
    $this->actingAs($staffOff)->withSession(['school_id' => $off->id])
        ->get('/applications/'.$appOff->id)->assertOk()
        ->assertInertia(fn ($page) => $page->where('sis', null));
});
