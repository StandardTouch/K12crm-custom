<?php

use App\Services\ResponseTime;
use App\Services\Tickets;
use Illuminate\Support\Carbon;

function weekendSchool(string $country, string $timezone, array $settings = [])
{
    $school = makeSchool('w'.strtolower($country));
    $school->update(['country' => $country, 'timezone' => $timezone, 'settings' => $settings + ['setup' => []]]);

    return $school->fresh();
}

function dueLocal($school, string $start, int $hours): string
{
    return Carbon::instance(Tickets::dueAt(Carbon::parse($start, $school->timezone), $hours, $school))
        ->setTimezone($school->timezone)->format('Y-m-d H:i');
}

it('skips Friday and Saturday', function (string $country, string $timezone) {
    expect(dueLocal(weekendSchool($country, $timezone), '2026-12-17 15:00', 24))->toBe('2026-12-22 15:00');
})->with([['OM', 'Asia/Muscat'], ['KW', 'Asia/Kuwait'], ['QA', 'Asia/Qatar'], ['BH', 'Asia/Bahrain']]);

it('works Friday in the UAE', function () {
    expect(dueLocal(weekendSchool('AE', 'Asia/Dubai'), '2026-12-18 15:00', 4))->toBe('2026-12-21 11:00');
});

it('lets the school setting override the country', function () {
    $school = weekendSchool('OM', 'Asia/Muscat', ['response' => ['weekend' => ['sat', 'sun']]]);
    expect(dueLocal($school, '2026-12-18 15:00', 4))->toBe('2026-12-21 11:00')
        ->and(inSchool($school, fn () => ResponseTime::rules()['weekend']))->toBe(['sat', 'sun']);
});

it('takes the response weekend from the country', function (string $country, array $weekend) {
    $school = weekendSchool($country, 'Asia/Dubai');
    expect(inSchool($school, fn () => ResponseTime::rules()['weekend']))->toBe($weekend);
})->with([['AE', ['sat', 'sun']], ['OM', ['fri', 'sat']]]);
