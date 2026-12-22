<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\NoticeDelivery;
use App\Notifications\Sis\RegisterOverdue;
use App\Notifications\Sis\RegistersNotTaken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

// Monday 21 Dec 2026, 10:30 in Dubai: past the 09:30 cut-off.
beforeEach(fn () => Carbon::setTestNow(Carbon::parse('2026-12-21 10:30', 'Asia/Dubai')));
afterEach(fn () => Carbon::setTestNow());

function aoAs($user, $school)
{
    return test()->actingAs($user, 'web')->withSession(['school_id' => $school->id]);
}

it('creates and flags registers nobody opened, and tells the office once', function () {
    Notification::fake();
    $f = s1TeacherFixture();
    $registrar = staffIn($f['school'], 'Registrar', 'reg-ao@alpha.test');

    test()->artisan('sis:attendance-overdue')->assertSuccessful();
    test()->artisan('sis:attendance-overdue')->assertSuccessful();

    inSchool($f['school'], function () {
        expect(AttendanceRegister::count())->toBe(2)
            ->and(AttendanceRegister::whereNotNull('overdue_flagged_at')->count())->toBe(2)
            ->and(NoticeDelivery::where('dedupe_key', 'like', 'registers_not_taken:%')->count())->toBeGreaterThan(0);
    });
    Notification::assertSentToTimes($f['teacher'], RegisterOverdue::class, 1);
    Notification::assertSentToTimes($registrar, RegistersNotTaken::class, 1);
    Notification::assertNotSentTo($f['teacher'], RegistersNotTaken::class);
});

it('refuses to open a register for a future date or a weekend', function () {
    $f = s1TeacherFixture();

    foreach (['2026-12-22', '2026-12-19'] as $day) {
        aoAs($f['teacher'], $f['school'])->get("/sis/attendance/register/{$f['sectionOne']->id}/{$day}")->assertRedirect()->assertSessionHas('error');
    }
    inSchool($f['school'], fn () => expect(AttendanceRegister::count())->toBe(0));
});

it('lets the office remind teachers, and refuses a teacher', function () {
    Notification::fake();
    $f = s1TeacherFixture();
    $registrar = staffIn($f['school'], 'Registrar', 'reg-ao@alpha.test');
    $data = ['section_id' => $f['sectionOne']->id, 'date' => '2026-12-21', 'session' => 'day'];

    aoAs($f['teacher'], $f['school'])->post('/sis/attendance/remind', $data)->assertForbidden();
    aoAs($registrar, $f['school'])->post('/sis/attendance/remind', $data)->assertRedirect();
    Notification::assertSentTo($f['teacher'], RegisterOverdue::class);
});
