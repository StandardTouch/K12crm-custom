<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\ContactPreference;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Message;
use App\Models\Sis\AttendanceMark;
use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\Notice;
use App\Models\Sis\NoticeDelivery;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\Enrollment;
use App\Models\Sis\StaffAssignment;
use App\Models\Student;
use App\Services\Sis\Attendance;
use App\Services\Sis\Slots\Slots;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

const NA_DAY = '2026-12-21';

/** Two families, one student each in two sections; the teacher takes section A. Alerts and notices on. */
function naFixture(bool $alertsOn = true): array
{
    $school = s1School('alpha', true);
    $year = s1Year($school);
    $campus = s1MainCampus($school);
    $sectionOne = s1Section($school, $year, 'A', $campus);
    $sectionTwo = s1Section($school, $year, 'B', $campus);
    $teacher = staffIn($school, 'Teacher');
    $registrar = staffIn($school, 'Registrar', 'reg-n@alpha.test');
    $since = Carbon::today()->subMonth()->toDateString();
    [$familyA] = s1Family($school, 'Ahmad', '0511111111');
    [$familyB] = s1Family($school, 'Bader', '0522222222');
    $a = s1Child($school, $familyA, 'Amal', 'Ahmad');
    $b = s1Child($school, $familyB, 'Bilal', 'Bader');
    inSchool($school, function () use ($teacher, $sectionOne, $since, $a, $b, $sectionTwo, $familyA) {
        StaffAssignment::create(['user_id' => $teacher->id, 'section_id' => $sectionOne->id, 'role' => 'teacher', 'starts_on' => $since]);
        foreach ([[$a, $sectionOne], [$b, $sectionTwo]] as [$student, $section]) {
            $enrollment = Enrollment::create([
                'student_id' => $student->id, 'academic_year_id' => $section->academic_year_id, 'campus_id' => $section->campus_id,
                'grade_id' => $section->grade_id, 'status' => 'active', 'starts_on' => $since, 'source' => 'direct',
            ]);
            SectionPlacement::create(['enrollment_id' => $enrollment->id, 'student_id' => $student->id, 'section_id' => $section->id, 'starts_on' => $since]);
        }
        Family::where('id', $familyA->id)->update(['preferred_channel' => 'email']);
    });
    inSchool($school, function () use ($school, $alertsOn) {
        $settings = $school->fresh()->settings ?? [];
        data_set($settings, 'sis.alerts.absence.enabled', $alertsOn);
        data_set($settings, 'sis.alerts.absence.time', '10:00');
        $school->fresh()->forceFill(['settings' => $settings])->save();
    });
    $guardianA = inSchool($school, fn () => Guardian::where('family_id', $familyA->id)->firstOrFail());
    $guardianB = inSchool($school, fn () => Guardian::where('family_id', $familyB->id)->firstOrFail());

    return compact('school', 'year', 'campus', 'sectionOne', 'sectionTwo', 'teacher', 'registrar', 'a', 'b', 'guardianA', 'guardianB');
}

/** Opens and submits section A's register for the day, with Amal absent. */
function naSubmitAbsence(array $f): void
{
    $register = inSchool($f['school'], fn () => Attendance::open($f['sectionOne'], Carbon::parse(NA_DAY), $f['teacher']));
    inSchool($f['school'], fn () => Attendance::submit($register, $f['teacher'], [['student_id' => $f['a']->id, 'code' => 'A']]));
}

function naAt(string $time, callable $fn)
{
    Carbon::setTestNow(Carbon::parse(NA_DAY.' '.$time, 'Asia/Dubai'));
    try {
        $fn();
    } finally {
        Carbon::setTestNow();
    }
}

it('sends one absence alert per guardian at the alert time, and never twice', function () {
    $f = naFixture();
    naSubmitAbsence($f);

    naAt('09:00', function () { $this->artisan('sis:absence-alerts')->assertSuccessful(); });
    inSchool($f['school'], fn () => expect(NoticeDelivery::where('kind', 'absence')->count())->toBe(0));

    naAt('10:05', function () use ($f) {
        $this->artisan('sis:absence-alerts')->assertSuccessful();
        $this->artisan('sis:absence-alerts')->assertSuccessful();
    });

    inSchool($f['school'], function () use ($f) {
        $deliveries = NoticeDelivery::where('kind', 'absence')->get();
        expect($deliveries)->toHaveCount(1)
            ->and($deliveries->first()->guardian_id)->toBe($f['guardianA']->id)
            ->and($deliveries->first()->channel)->toBe('email')
            ->and($deliveries->first()->status)->toBe('sent');
        $message = Message::where('channel', 'email')->firstOrFail();
        expect($message->subject)->toContain('Amal Ahmad')
            ->and($message->body)->toContain('Amal Ahmad')
            ->and($message->body)->toContain('مرحبًا');
    });
});

it('does not send absence alerts while the setting is off', function () {
    $f = naFixture(alertsOn: false);
    naSubmitAbsence($f);

    naAt('10:30', function () { $this->artisan('sis:absence-alerts')->assertSuccessful(); });

    inSchool($f['school'], fn () => expect(NoticeDelivery::count())->toBe(0));
});

it('respects a contact opt-out and logs it without sending', function () {
    $f = naFixture();
    naSubmitAbsence($f);
    inSchool($f['school'], fn () => ContactPreference::create(['contact' => $f['guardianA']->email, 'channel' => 'all', 'kind' => 'opt_out']));
    $before = Message::count();

    naAt('10:05', function () { $this->artisan('sis:absence-alerts')->assertSuccessful(); });

    inSchool($f['school'], fn () => expect(NoticeDelivery::where('kind', 'absence')->first()->status)->toBe('skipped_opt_out'));
    expect(Message::count())->toBe($before);
});

it('sends a school-wide notice to guardians on portal and email, and the parent sees it with a read mark', function () {
    $f = naFixture();

    $this->actingAs($f['registrar'], 'web')->withSession(['school_id' => $f['school']->id])->post('/sis/notices', [
        'title' => 'School closed on Thursday', 'body_en' => 'The school is closed on Thursday.', 'body_ar' => 'المدرسة مغلقة يوم الخميس.',
        'audience_type' => 'school', 'recipients' => ['guardians'], 'channels' => ['portal', 'email'], 'save_as' => 'send',
    ])->assertSessionHas('success');

    inSchool($f['school'], function () use ($f) {
        $notice = Notice::firstOrFail();
        expect($notice->status)->toBe('sent');
        expect(NoticeDelivery::where('notice_id', $notice->id)->where('channel', 'portal')->count())->toBe(2);
        expect(NoticeDelivery::where('notice_id', $notice->id)->where('channel', 'email')->count())->toBe(2);
    });

    $this->actingAs($f['registrar'], 'web')->withSession(['school_id' => $f['school']->id])->get('/sis/notices')->assertOk();
    $this->actingAs($f['registrar'], 'web')->withSession(['school_id' => $f['school']->id])
        ->get('/sis/notices/'.inSchool($f['school'], fn () => Notice::firstOrFail()->id))->assertOk();

    $portal = inSchool($f['school'], fn () => NoticeDelivery::where('guardian_id', $f['guardianA']->id)->where('channel', 'portal')->firstOrFail());
    inSchool($f['school'], function () use ($f) {
        $slots = Slots::for(Slots::PARENT_SECTIONS, $f['guardianA'], $f['a']);
        expect(Slots::find($slots, 'notices'))->not->toBeNull();
        $props = Slots::find($slots, 'notices')->props($f['guardianA'], $f['a']);
        expect($props['unread'])->toBe(1)->and($props['notices'][0]['title'])->toBe('School closed on Thursday');
    });

    $this->actingAs($f['guardianA'], 'parent')->post("/parent/sis/notices/{$portal->id}/read")->assertRedirect();
    inSchool($f['school'], fn () => expect(NoticeDelivery::find($portal->id)->read_at)->not->toBeNull());
    $this->actingAs($f['guardianB'], 'parent')->post("/parent/sis/notices/{$portal->id}/read")->assertNotFound();
});

it('sends a section notice only to families of students in that section', function () {
    $f = naFixture();
    $this->actingAs($f['registrar'], 'web')->withSession(['school_id' => $f['school']->id])->post('/sis/notices', [
        'title' => 'Section A trip', 'body_en' => 'Trip on Monday.', 'audience_type' => 'section', 'audience_ids' => [$f['sectionOne']->id],
        'recipients' => ['guardians'], 'channels' => ['portal'], 'save_as' => 'send',
    ])->assertSessionHas('success');

    inSchool($f['school'], function () use ($f) {
        $guardians = NoticeDelivery::where('channel', 'portal')->pluck('guardian_id')->all();
        expect($guardians)->toBe([$f['guardianA']->id]);
    });
});

it('holds a notice for a second person to approve when approval is on', function () {
    $f = naFixture();
    inSchool($f['school'], function () {
        $settings = Tenant::school()->fresh()->settings ?? [];
        data_set($settings, 'sis.notices.require_approval', true);
        Tenant::school()->fresh()->forceFill(['settings' => $settings])->save();
    });
    $second = staffIn($f['school'], 'Registrar', 'reg-n2@alpha.test');

    $this->actingAs($f['registrar'], 'web')->withSession(['school_id' => $f['school']->id])->post('/sis/notices', [
        'title' => 'Uniform day', 'body_en' => 'Wear sports kit.', 'audience_type' => 'school', 'recipients' => ['guardians'],
        'channels' => ['portal'], 'save_as' => 'send',
    ]);
    $notice = inSchool($f['school'], fn () => Notice::firstOrFail());
    expect($notice->status)->toBe('pending_approval');

    $this->actingAs($f['registrar'], 'web')->withSession(['school_id' => $f['school']->id])
        ->post("/sis/notices/{$notice->id}/approve")->assertForbidden();

    $this->actingAs($second, 'web')->withSession(['school_id' => $f['school']->id])
        ->post("/sis/notices/{$notice->id}/approve")->assertRedirect();

    inSchool($f['school'], function () use ($notice) {
        $notice->refresh();
        expect($notice->status)->toBe('sent')->and($notice->approved_by)->not->toBeNull();
        expect(NoticeDelivery::where('notice_id', $notice->id)->count())->toBe(2);
    });
});

it('sends a scheduled notice when its time comes, and not before', function () {
    $f = naFixture();
    $when = Carbon::parse(NA_DAY.' 12:00', 'Asia/Dubai');
    Carbon::setTestNow(Carbon::parse(NA_DAY.' 09:00', 'Asia/Dubai'));
    try {
        $this->actingAs($f['registrar'], 'web')->withSession(['school_id' => $f['school']->id])->post('/sis/notices', [
            'title' => 'Later', 'body_en' => 'Later today.', 'audience_type' => 'school', 'recipients' => ['guardians'],
            'channels' => ['portal'], 'save_as' => 'send', 'scheduled_for' => $when->format('Y-m-d H:i:s'),
        ])->assertSessionHas('success');
        expect(inSchool($f['school'], fn () => Notice::firstOrFail()->status))->toBe('scheduled');
        $this->artisan('sis:send-notices')->assertSuccessful();
        expect(inSchool($f['school'], fn () => Notice::firstOrFail()->status))->toBe('scheduled');
    } finally {
        Carbon::setTestNow();
    }

    Carbon::setTestNow($when->copy()->addMinute());
    try {
        $this->artisan('sis:send-notices')->assertSuccessful();
    } finally {
        Carbon::setTestNow();
    }
    expect(inSchool($f['school'], fn () => Notice::firstOrFail()->status))->toBe('sent');
});
