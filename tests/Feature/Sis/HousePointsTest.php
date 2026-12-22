<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Sis\BehaviourRecord;
use App\Models\Sis\House;
use App\Models\Sis\HouseMember;
use App\Models\Sis\HousePoint;
use App\Models\Sis\NoticeDelivery;
use App\Services\Sis\Houses;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\Wellbeing;

function hpFixture(): array
{
    $f = s1TeacherFixture();
    [$f['red'], $f['blue']] = inSchool($f['school'], function () use ($f) {
        $red = House::create(['name' => 'Red', 'color' => '#f00']);
        $blue = House::create(['name' => 'Blue', 'color' => '#00f']);
        HouseMember::create(['student_id' => $f['a']->id, 'house_id' => $red->id]);

        return [$red, $blue];
    });
    $f['principal'] = staffIn($f['school'], 'Safeguarding lead', 'principal-hp@alpha.test');

    return $f;
}

function hpBehaviour(array $f, $student, array $extra = []): BehaviourRecord
{
    return inSchool($f['school'], fn () => Wellbeing::addBehaviour($student, $extra + [
        'kind' => 'positive', 'occurred_on' => now()->toDateString(), 'points' => 5, 'description' => 'Helped',
    ], $f['principal']));
}

it('sends behaviour points to the student own house, and none without a house or with the setting off', function () {
    $f = hpFixture();
    hpBehaviour($f, $f['a']);
    hpBehaviour($f, $f['b']);
    inSchool($f['school'], fn () => expect(HousePoint::count())->toBe(1)->and(HousePoint::first()->house_id)->toBe($f['red']->id));

    $settings = $f['school']->settings ?? [];
    data_set($settings, 'sis.behaviour.points_to_house', false);
    $f['school']->forceFill(['settings' => $settings])->save();
    $f['school'] = $f['school']->fresh();
    hpBehaviour($f, $f['a']);
    inSchool($f['school'], fn () => expect(HousePoint::count())->toBe(1));
});

it('refuses points to another house, and voiding removes points from the leaderboard', function () {
    $f = hpFixture();
    expect(fn () => inSchool($f['school'], fn () => Houses::award($f['blue'], $f['a'], 3, 'x', $f['principal'])))->toThrow(SisRuleException::class);

    $record = hpBehaviour($f, $f['a']);
    $url = "/sis/wellbeing/behaviour/{$record->id}/void";
    $as = fn () => test()->actingAs($f['principal'], 'web')->withSession(['school_id' => $f['school']->id]);
    $as()->post($url, [])->assertSessionHasErrors('reason');
    $as()->post($url, ['reason' => 'Entered twice'])->assertSessionHas('success');

    inSchool($f['school'], function () use ($f) {
        expect(collect(Houses::leaderboard())->sum('points'))->toEqual(0)
            ->and(BehaviourRecord::first()->voided_at)->not->toBeNull()
            ->and(Wellbeing::behaviour($f['a'])['points'])->toBe(0);
    });

    $other = s1School('beta', true);
    $outsider = staffIn($other, 'Safeguarding lead', 'p@beta.test');
    test()->actingAs($outsider, 'web')->withSession(['school_id' => $other->id])->post($url, ['reason' => 'nope nope'])->assertNotFound();
});

it('messages the family once when asked', function () {
    $f = hpFixture();
    hpBehaviour($f, $f['a'], ['send_message' => true]);
    inSchool($f['school'], fn () => expect(NoticeDelivery::where('kind', 'behaviour')->count())->toBe(1));
});
