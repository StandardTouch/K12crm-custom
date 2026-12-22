<?php

require_once __DIR__.'/../../Support/SisGradebookHelpers.php';

use App\Models\Sis\AuditLog;
use App\Models\Sis\Notice;
use App\Models\Sis\NoticeDelivery;
use App\Models\Sis\ScoreCorrection;
use App\Models\Sis\StaffAssignment;
use App\Models\Sis\Subject;
use App\Services\Sis\Gradebook;
use Illuminate\Support\Carbon;

function actingIn(array $f, $user)
{
    return test()->actingAs($user)->withSession(['school_id' => $f['school']->id]);
}

/** A homeroom teacher of the report fixture's section. */
function noticeFixture(): array
{
    $f = gbReportFixture();
    $homeroom = staffIn($f['school'], 'Homeroom teacher', 'home@'.$f['school']->slug.'.test');
    inSchool($f['school'], fn () => StaffAssignment::create([
        'user_id' => $homeroom->id, 'section_id' => $f['section']->id, 'role' => 'homeroom', 'starts_on' => Carbon::today()->subMonth()->toDateString(),
    ]));

    return $f + compact('homeroom');
}

function noticeData(array $over): array
{
    return $over + ['title' => 'Trip', 'body_en' => 'Bring lunch', 'recipients' => ['guardians'], 'channels' => ['portal'], 'save_as' => 'send'];
}

it('lets a head of department grade only subjects they head', function () {
    $f = gbFixture();
    inSchool($f['school'], function () use ($f) {
        expect(Gradebook::canGrade($f['head'], $f['group']))->toBeTrue()
            ->and(Gradebook::classGroupsFor($f['head'])->pluck('id')->all())->toBe([$f['group']->id]);

        Subject::query()->update(['head_user_id' => null]);

        expect(Gradebook::canGrade($f['head'], $f['group']))->toBeFalse()
            ->and(Gradebook::classGroupsFor($f['head']))->toHaveCount(0);
    });
});

it('stops anyone deciding their own correction, and lets a school administrator decide the head\'s', function () {
    $f = gbFixture();
    $quiz = gbAssessments($f)['quiz'];
    $admin = staffIn($f['school'], 'School administrator', 'gb-admin@'.$f['school']->slug.'.test');
    $correction = inSchool($f['school'], function () use ($f, $quiz) {
        Gradebook::saveScores($quiz, [['student_id' => $f['students'][0]->id, 'status' => 'scored', 'score' => 10]], $f['teacher']);
        Gradebook::lock($f['group'], $f['period'], $f['head']);

        return Gradebook::requestCorrection($quiz->scores()->firstOrFail(), ['score' => 12, 'status' => 'scored'], 'Typo', $f['head']);
    });
    $url = "/sis/gradebook/corrections/{$correction->id}/decide";

    actingIn($f, $f['head'])->post($url, ['decision' => 'approve'])->assertSessionHasErrors('status');
    expect(inSchool($f['school'], fn () => ScoreCorrection::find($correction->id)->status))->toBe('pending');

    actingIn($f, $admin)->post($url, ['decision' => 'approve'])->assertSessionHasNoErrors();
    expect(inSchool($f['school'], fn () => ScoreCorrection::find($correction->id)->status))->toBe('approved');
});

it('limits report card generation to the teacher\'s sections', function () {
    $f = noticeFixture();
    $other = s1Section($f['school'], $f['year'], 'Other', $f['campus']);

    actingIn($f, $f['homeroom'])->post('/sis/reports/generate', ['grading_period_id' => $f['period']->id, 'section_id' => $other->id])->assertNotFound();
    actingIn($f, $f['homeroom'])->post('/sis/reports/generate', ['grading_period_id' => $f['period']->id, 'section_id' => $f['section']->id])->assertRedirect();
});

it('holds wide and paid notices from a teacher, and sends their own portal notice at once', function () {
    $f = noticeFixture();
    $as = fn () => actingIn($f, $f['homeroom']);
    $last = fn () => inSchool($f['school'], fn () => Notice::orderByDesc('id')->first());

    $as()->post('/sis/notices', noticeData(['audience_type' => 'school']))->assertSessionHasNoErrors();
    $wide = $last();
    expect($wide->status)->toBe('pending_approval');
    inSchool($f['school'], function () use ($wide) {
        expect(NoticeDelivery::where('notice_id', $wide->id)->count())->toBe(0)
            ->and(AuditLog::where('action', 'notice.held')->exists())->toBeTrue();
    });

    $as()->post('/sis/notices', noticeData(['audience_type' => 'section', 'audience_ids' => [$f['section']->id], 'channels' => ['sms']]));
    expect($last()->status)->toBe('pending_approval');

    $as()->post('/sis/notices', noticeData(['audience_type' => 'section', 'audience_ids' => [$f['section']->id]]));
    expect($last()->status)->toBe('sent');

    $other = s1Section($f['school'], $f['year'], 'Other', $f['campus']);
    $as()->post('/sis/notices', noticeData(['audience_type' => 'section', 'audience_ids' => [$other->id]]))
        ->assertSessionHasErrors(['title' => __('sis_notices.error_audience_not_yours')]);

    $colleague = staffIn($f['school'], 'Homeroom teacher', 'home2@'.$f['school']->slug.'.test');
    actingIn($f, $colleague)->post("/sis/notices/{$wide->id}/approve")->assertForbidden();
    actingIn($f, $f['registrar'])->post("/sis/notices/{$wide->id}/approve")->assertSessionHasNoErrors();
    expect(inSchool($f['school'], fn () => $wide->fresh()->status))->toBe('sent');
});

it('needs sis_exams.approve to approve imported results', function () {
    $f = gbReportFixture();
    $head = staffIn($f['school'], 'Head of department', 'exam-hod@'.$f['school']->slug.'.test');
    $session = inSchool($f['school'], fn () => \App\Models\Sis\ExamSession::create([
        'academic_year_id' => $f['year']->id, 'name' => 'Mocks', 'kind' => 'internal', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-05',
    ]));

    actingIn($f, $head)->post("/sis/exams/sessions/{$session->id}/results/approve")->assertForbidden();
    actingIn($f, $f['registrar'])->post("/sis/exams/sessions/{$session->id}/results/approve")->assertRedirect();
});

it('lets a subject teacher publish only their own conference slots', function () {
    $f = gbFixture();
    $slot = fn (int $teacherId) => [
        'title' => 'Meetings', 'event_date' => Carbon::today()->addWeek()->toDateString(),
        'slots' => [['teacher_id' => $teacherId, 'starts_at' => '10:00', 'ends_at' => '10:15']],
    ];

    actingIn($f, $f['teacher'])->post('/sis/family-workflows/conferences', $slot($f['other']->id))->assertSessionHasErrors('slots');
    actingIn($f, $f['teacher'])->post('/sis/family-workflows/conferences', $slot($f['teacher']->id))->assertSessionHasNoErrors();
    actingIn($f, $f['teacher'])->get('/sis/family-workflows')->assertOk()->assertInertia(fn ($page) => $page
        ->where('canViewFamilies', false)->has('letters', 0));
});
