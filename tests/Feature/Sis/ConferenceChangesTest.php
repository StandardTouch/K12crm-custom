<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Guardian;
use App\Models\Sis\ConferenceEvent;
use App\Models\Sis\Enrollment;
use App\Models\Sis\NoticeDelivery;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StaffAssignment;
use App\Notifications\Sis\ConferenceBookingChanged;
use App\Services\Sis\FamilyWorkflows;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

const CC_DAY = '2026-12-24';

beforeEach(fn () => Carbon::setTestNow(Carbon::parse('2026-12-21 10:00', 'Asia/Dubai')));
afterEach(fn () => Carbon::setTestNow());

function ccFixture(): array
{
    $f = s1TeacherFixture();
    $f['guardianA'] = inSchool($f['school'], fn () => Guardian::where('family_id', $f['a']->family_id)->firstOrFail());
    $f['guardianB'] = inSchool($f['school'], fn () => Guardian::where('family_id', $f['b']->family_id)->firstOrFail());
    $f['principal'] = staffIn($f['school'], 'Registrar', 'principal-cc@alpha.test');
    $f['event'] = inSchool($f['school'], fn () => FamilyWorkflows::publishEvent('Parent evening', CC_DAY, [
        ['teacher_id' => $f['teacher']->id, 'starts_at' => '16:00', 'ends_at' => '16:15'],
        ['teacher_id' => $f['teacher']->id, 'starts_at' => '16:15', 'ends_at' => '16:30'],
    ], $f['teacher']));
    $f['slot'] = inSchool($f['school'], fn () => $f['event']->slots()->orderBy('id')->firstOrFail());

    return $f;
}

function ccBook(array $f): void
{
    inSchool($f['school'], fn () => FamilyWorkflows::book($f['slot'], $f['a'], $f['guardianA']));
}

it('notifies on booking and lets the parent cancel before the cut-off only', function () {
    Notification::fake();
    $f = ccFixture();
    ccBook($f);
    Notification::assertSentTo($f['teacher'], ConferenceBookingChanged::class);
    inSchool($f['school'], fn () => expect(NoticeDelivery::where('kind', 'conference')->count())->toBe(1));
    $url = "/parent/sis/conference-slots/{$f['slot']->id}/cancel/{$f['a']->id}";

    test()->actingAs($f['guardianB'], 'parent')->post($url)->assertNotFound();

    Carbon::setTestNow(Carbon::parse(CC_DAY.' 09:00', 'Asia/Dubai'));
    test()->flushSession();
    test()->actingAs($f['guardianA'], 'parent')->post($url)->assertSessionHasErrors('slot');

    Carbon::setTestNow(Carbon::parse('2026-12-21 10:00', 'Asia/Dubai'));
    test()->flushSession();
    test()->actingAs($f['guardianA'], 'parent')->post($url)->assertSessionHas('success');
    inSchool($f['school'], fn () => expect($f['slot']->fresh()->booked_at)->toBeNull());
});

it('lets staff move and cancel a day, telling booked families', function () {
    $f = ccFixture();
    ccBook($f);
    $as = fn ($user) => test()->actingAs($user, 'web')->withSession(['school_id' => $f['school']->id]);
    $url = "/sis/family-workflows/conferences/{$f['event']->id}";

    $as($f['teacher'])->put($url, ['title' => 'X', 'event_date' => '2026-12-28'])->assertForbidden();
    $as($f['principal'])->put($url, ['title' => 'Parent evening', 'event_date' => '2026-12-28'])->assertSessionHas('success');
    $as($f['principal'])->delete("/sis/family-workflows/conference-slots/{$f['slot']->id}")->assertSessionHasErrors('event');
    $as($f['principal'])->post("{$url}/cancel", ['reason' => 'Weather'])->assertSessionHas('success');
    $as($f['principal'])->post("{$url}/cancel", ['reason' => 'Weather'])->assertSessionHasErrors('event');

    inSchool($f['school'], function () {
        expect(ConferenceEvent::first()->cancelled_at)->not->toBeNull()
            ->and(NoticeDelivery::where('kind', 'conference')->count())->toBe(3);
    });
});
