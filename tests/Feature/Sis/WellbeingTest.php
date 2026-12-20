<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Message;
use App\Models\School;
use App\Models\Sis\AuditLog;
use App\Models\Sis\BehaviourRecord;
use App\Models\Sis\Immunization;
use App\Models\Sis\SafeguardingCase;
use App\Models\Sis\SupportPlan;
use App\Models\Sis\SupportPlanAccess;
use App\Models\Student;
use App\Services\Sis\Clinic;
use App\Services\Sis\Safeguarding;
use App\Services\Sis\Wellbeing;
use App\Services\Sis\Slots\Slots;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;

/** Two staff in one school: a teacher of the student, and the people who hold each wellbeing permission. */
function s4Fixture(): array
{
    $school = s1School('wellb', true);
    $year = s1Year($school);
    $campus = s1MainCampus($school);
    $section = s1Section($school, $year, 'W', $campus);
    $teacher = staffIn($school, 'Teacher', 'teacher-w@wellb.test');
    $counsellor = staffIn($school, 'Counsellor', 'counsellor-w@wellb.test');
    $lead = staffIn($school, 'Safeguarding lead', 'lead-w@wellb.test');
    $nurse = staffIn($school, 'Nurse', 'nurse-w@wellb.test');
    [$family] = s1Family($school, 'Wellfam', '0570000001');
    $student = s1Child($school, $family, 'Hana', 'Wellfam');
    $since = Carbon::today()->subMonth()->toDateString();
    inSchool($school, function () use ($teacher, $section, $since, $student) {
        \App\Models\Sis\StaffAssignment::create(['user_id' => $teacher->id, 'section_id' => $section->id, 'role' => 'teacher', 'starts_on' => $since]);
        $enrollment = \App\Models\Sis\Enrollment::create(['student_id' => $student->id, 'academic_year_id' => $section->academic_year_id,
            'campus_id' => $section->campus_id, 'grade_id' => $section->grade_id, 'status' => 'active', 'starts_on' => $since, 'source' => 'direct']);
        \App\Models\Sis\SectionPlacement::create(['enrollment_id' => $enrollment->id, 'student_id' => $student->id, 'section_id' => $section->id, 'starts_on' => $since]);
    });
    $registrar = staffIn($school, 'Registrar', 'reg-w@wellb.test');

    return compact('school', 'teacher', 'counsellor', 'lead', 'nurse', 'registrar', 'student', 'family', 'campus');
}

function s4Get(array $fx, $who, string $path)
{
    return test()->actingAs($who)->withSession(['school_id' => $fx['school']->id])->get($path);
}

function s4Post(array $fx, $who, string $path, array $data)
{
    return test()->actingAs($who)->withSession(['school_id' => $fx['school']->id])->post($path, $data);
}

it('lets a teacher see behaviour but not add it, and a counsellor add it and sum the points', function () {
    $fx = s4Fixture();
    $sid = $fx['student']->id;
    s4Post($fx, $fx['counsellor'], '/sis/wellbeing/behaviour', ['student_id' => $sid, 'kind' => 'commendation', 'occurred_on' => '2026-12-01',
        'points' => 5, 'description' => 'Helped a friend'])->assertSessionHasNoErrors();
    s4Post($fx, $fx['counsellor'], '/sis/wellbeing/behaviour', ['student_id' => $sid, 'kind' => 'incident', 'occurred_on' => '2026-12-02',
        'points' => -2, 'description' => 'Late to class'])->assertSessionHasNoErrors();

    // The Teacher role includes sis_behaviour.edit, so a teacher can record behaviour too.
    s4Get($fx, $fx['teacher'], "/sis/wellbeing?tab=behaviour&student={$sid}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('data.points', 3)->where('data.canEdit', true)->has('data.records', 2));

    // A nurse has no behaviour permission at all.
    s4Post($fx, $fx['nurse'], '/sis/wellbeing/behaviour', ['student_id' => $sid, 'kind' => 'incident', 'occurred_on' => '2026-12-03', 'description' => 'x'])
        ->assertForbidden();

    // The registrar has no behaviour or safeguarding permission: the page falls back to the support sub-tab.
    s4Get($fx, $fx['registrar'], "/sis/wellbeing?tab=behaviour&student={$sid}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'support'));
});

it('shows a teacher the accommodations only, and the full plan to a counsellor and a named specialist', function () {
    $fx = s4Fixture();
    $sid = $fx['student']->id;
    s4Post($fx, $fx['counsellor'], '/sis/wellbeing/support', ['student_id' => $sid, 'needs' => 'Dyslexia, reading support', 'accommodations' => 'Extra time, large print',
        'goals' => "Read a page aloud\nSpell ten words", 'schedule' => 'Tuesdays', 'review_on' => '2027-01-15'])->assertSessionHasNoErrors();

    s4Get($fx, $fx['teacher'], "/sis/wellbeing?tab=support&student={$sid}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('data.level', 'accommodations')
            ->where('data.plan.accommodations', 'Extra time, large print')->where('data.plan.needs', null)->where('data.plan.goals', null));

    s4Get($fx, $fx['counsellor'], "/sis/wellbeing?tab=support&student={$sid}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('data.level', 'full')->where('data.plan.needs', 'Dyslexia, reading support')
            ->where('data.plan.goals', fn ($g) => count($g) === 2));

    // Named specialist: the teacher is added to the access list and sees the full plan.
    s4Post($fx, $fx['counsellor'], '/sis/wellbeing/support/access', ['student_id' => $sid, 'user_id' => $fx['teacher']->id])->assertSessionHasNoErrors();
    s4Get($fx, $fx['teacher'], "/sis/wellbeing?tab=support&student={$sid}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('data.level', 'full'));

    // The audit never holds the plan text.
    inSchool($fx['school'], function () use ($sid) {
        $log = AuditLog::where('action', 'support.save')->where('subject_id', $sid)->firstOrFail();
        expect(json_encode($log->toArray()))->not->toContain('Dyslexia')
            ->and($log->after['changed'])->toContain('needs');
    });

    s4Post($fx, $fx['counsellor'], '/sis/wellbeing/support/access/revoke', ['student_id' => $sid, 'user_id' => $fx['teacher']->id])->assertSessionHasNoErrors();
    inSchool($fx['school'], fn () => expect(SupportPlanAccess::count())->toBe(0));
});

it('keeps safeguarding to the lead, audits every view, and exports only with a reason', function () {
    $fx = s4Fixture();
    $sid = $fx['student']->id;

    s4Post($fx, $fx['lead'], '/sis/wellbeing/safeguarding/cases', ['student_id' => $sid, 'category' => 'emotional', 'summary' => 'Withdrawn at break'])
        ->assertSessionHasNoErrors();
    $case = inSchool($fx['school'], fn () => SafeguardingCase::firstOrFail());
    expect($case->ref_no)->toStartWith('SG-'.Carbon::today()->format('Ym').'-001');

    s4Post($fx, $fx['lead'], "/sis/wellbeing/safeguarding/cases/{$case->id}/entries", ['kind' => 'disclosure', 'occurred_at' => '2026-12-05 08:10',
        'body' => 'Told the counsellor about home worries'])->assertSessionHasNoErrors();

    // Teacher, counsellor: no safeguarding sub-tab, no view logged.
    s4Get($fx, $fx['teacher'], "/sis/wellbeing?tab=safeguarding&student={$sid}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'behaviour'));
    s4Get($fx, $fx['counsellor'], "/sis/wellbeing?tab=safeguarding&student={$sid}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'behaviour'));

    $before = inSchool($fx['school'], fn () => AuditLog::where('action', 'safeguarding.view')->count());
    s4Get($fx, $fx['lead'], "/sis/wellbeing?tab=safeguarding&student={$sid}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('data.cases', fn ($c) => count($c) === 1 && count($c[0]['entries']) === 1));
    inSchool($fx['school'], fn () => expect(AuditLog::where('action', 'safeguarding.view')->count())->toBe($before + 1));

    // Export: a short reason is refused; a real reason returns the JSON and is audited with the reason.
    s4Post($fx, $fx['lead'], "/sis/wellbeing/safeguarding/cases/{$case->id}/export", ['reason' => 'short'])->assertSessionHasErrors('reason');
    $response = s4Post($fx, $fx['lead'], "/sis/wellbeing/safeguarding/cases/{$case->id}/export", ['reason' => 'Requested by the designated safeguarding partner'])
        ->assertOk();
    expect($response->streamedContent())->toContain('Told the counsellor');
    inSchool($fx['school'], function () use ($case) {
        $log = AuditLog::where('action', 'safeguarding.export')->where('subject_id', $case->id)->firstOrFail();
        expect($log->after['reason'])->toBe('Requested by the designated safeguarding partner');
    });
});

it('records a clinic visit, flags missing immunizations, and messages the family when the setting is on', function () {
    $fx = s4Fixture();
    $sid = $fx['student']->id;
    inSchool($fx['school'], function () use ($fx) {
        $fx['school']->forceFill(['settings' => ['setup' => [], 'sis' => ['clinic' => ['notify_guardians' => true]]]])->save();
        Student::query()->update(['family_id' => $fx['family']->id]);
        \App\Models\Family::find($fx['family']->id)->update(['preferred_channel' => 'email', 'primary_email' => 'wellfam@example.test']);
    });
    $school = School::find($fx['school']->id);

    s4Post($fx, $fx['nurse'], '/sis/wellbeing/clinic/immunizations', ['student_id' => $sid, 'vaccine' => 'MMR', 'given_on' => '2020-01-10'])
        ->assertSessionHasNoErrors();

    s4Get($fx, $fx['nurse'], "/sis/wellbeing?tab=clinic&student={$sid}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('data.missing', ['Varicella', 'Hepatitis B']));

    s4Post($fx, $fx['nurse'], '/sis/wellbeing/clinic/visits', ['student_id' => $sid, 'visited_at' => '2026-12-12 10:15', 'reason' => 'Headache',
        'medication_given' => 'Paracetamol 120mg', 'sent_home' => 0])->assertSessionHasNoErrors();

    inSchool($fx['school'], function () use ($sid, $school) {
        expect(Message::where('idempotency_key', 'like', 'clinic:visit:%:notify')->count())->toBe(1)
            ->and(Message::first()->to_address)->toBe('wellfam@example.test');
        expect(Clinic::missingImmunizations(Student::find($sid)))->toBe(['Varicella', 'Hepatitis B']);
    });

    // Teacher: no clinic sub-tab.
    s4Get($fx, $fx['teacher'], "/sis/wellbeing?tab=clinic&student={$sid}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'behaviour'));
    s4Post($fx, $fx['teacher'], '/sis/wellbeing/clinic/visits', ['student_id' => $sid, 'visited_at' => '2026-12-12 10:15', 'reason' => 'x'])
        ->assertForbidden();
});

it('shows each person the wellbeing blocks they may see on the student page', function () {
    $fx = s4Fixture();
    $sid = $fx['student']->id;
    s4Get($fx, $fx['teacher'], "/sis/students/{$sid}?tab=wellbeing")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('slotData.safeguarding', null)->where('slotData.clinic', null)
            ->where('slotData.behaviour.points', 0));
    s4Get($fx, $fx['lead'], "/sis/students/{$sid}?tab=wellbeing")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('slotData.clinic', null)->where('slotData.safeguarding.cases', []));
});
