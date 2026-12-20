<?php

use App\Models\School;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\BellSchedule;
use App\Models\Sis\CalendarDay;
use App\Services\Sis\CountryRules;
use App\Services\Sis\SchoolCalendar;
use App\Services\Sis\SisDemo;
use App\Support\Tenant;
use Illuminate\Validation\ValidationException;

/** A school in a country with SIS on or off. */
function calSchool(string $slug, string $country = 'AE', bool $on = true): School
{
    $school = makeSchool($slug);
    $school->forceFill(['country' => $country, 'sis_enabled' => $on, 'sis_enabled_at' => $on ? now() : null])->save();

    return $school->fresh();
}

/** The 2026-27 year for the whole school. */
function calYear(School $school): AcademicYear
{
    return inSchool($school, fn () => AcademicYear::create([
        'school_id' => $school->id, 'campus_id' => null, 'name' => '2026-2027',
        'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30', 'status' => 'active',
    ]));
}

/** A bell schedule saved through the service. */
function calSchedule(School $school, array $overrides = []): BellSchedule
{
    $data = array_merge([
        'name_en' => 'Standard', 'name_ar' => null, 'kind' => 'normal', 'campus_id' => null,
        'is_default' => true, 'effective_from' => null, 'effective_to' => null,
        'periods' => [
            ['name' => 'Period 1', 'name_ar' => null, 'starts_at' => '07:30', 'ends_at' => '08:25', 'is_break' => false],
            ['name' => 'Period 2', 'name_ar' => null, 'starts_at' => '08:25', 'ends_at' => '09:20', 'is_break' => false],
        ],
    ], $overrides);

    return inSchool($school, fn () => SchoolCalendar::saveSchedule($data));
}

it('resolves the bell schedule: calendar day first, then the effective range, then the default', function () {
    $school = calSchool('cal-resolve');
    calYear($school);
    $default = calSchedule($school);
    $ramadan = calSchedule($school, [
        'name_en' => 'Ramadan', 'kind' => 'ramadan', 'is_default' => false,
        'effective_from' => '2027-02-08', 'effective_to' => '2027-03-09',
        'periods' => [['name' => 'Short 1', 'name_ar' => null, 'starts_at' => '09:00', 'ends_at' => '09:40', 'is_break' => false]],
    ]);
    $special = calSchedule($school, ['name_en' => 'Exam day', 'kind' => 'exam', 'is_default' => false, 'effective_from' => '2026-10-01', 'effective_to' => '2026-10-31']);

    inSchool($school, fn () => CalendarDay::create([
        'school_id' => $school->id, 'academic_year_id' => AcademicYear::first()->id, 'campus_id' => null,
        'date' => '2026-10-05', 'type' => 'exam', 'name_en' => 'Exam', 'bell_schedule_id' => $special->id,
    ]));

    inSchool($school, function () use ($school, $default, $ramadan, $special) {
        Tenant::set($school);
        expect(SchoolCalendar::scheduleFor('2026-10-05')->id)->toBe($special->id)
            ->and(SchoolCalendar::scheduleFor('2027-02-20')->id)->toBe($ramadan->id)
            ->and(SchoolCalendar::scheduleFor('2026-10-06')->id)->toBe($special->id)
            ->and(SchoolCalendar::scheduleFor('2026-12-21')->id)->toBe($default->id)
            ->and(SchoolCalendar::periodsFor('2026-12-21'))->toHaveCount(2);
    });
});

it('treats a holiday as closed with no periods, and a campus school day as open', function () {
    $school = calSchool('cal-holiday');
    $year = calYear($school);
    calSchedule($school);
    $campus = inSchool($school, fn () => \App\Models\Campus::first()->id);

    inSchool($school, function () use ($school, $year, $campus) {
        Tenant::set($school);
        CalendarDay::create(['school_id' => $school->id, 'academic_year_id' => $year->id, 'campus_id' => null, 'date' => '2026-12-22', 'type' => 'holiday', 'name_en' => 'Holiday']);
        CalendarDay::create(['school_id' => $school->id, 'academic_year_id' => $year->id, 'campus_id' => $campus, 'date' => '2026-12-19', 'type' => 'school', 'name_en' => 'Make-up day']);

        expect(SchoolCalendar::isSchoolDay('2026-12-22'))->toBeFalse()
            ->and(SchoolCalendar::periodsFor('2026-12-22'))->toHaveCount(0)
            ->and(SchoolCalendar::isSchoolDay('2026-12-19'))->toBeFalse()
            ->and(SchoolCalendar::isSchoolDay('2026-12-19', $campus))->toBeTrue()
            ->and(SchoolCalendar::isSchoolDay('2026-12-21'))->toBeTrue();
    });
});

it('gives each country its working week, and lets the school change it', function () {
    expect(CountryRules::workingDays('SA'))->toBe([1, 2, 3, 4, 7])
        ->and(CountryRules::workingDays('OM'))->toBe([1, 2, 3, 4, 7])
        ->and(CountryRules::workingDays('QA'))->toBe([1, 2, 3, 4, 7])
        ->and(CountryRules::workingDays('BH'))->toBe([1, 2, 3, 4, 7])
        ->and(CountryRules::workingDays('KW'))->toBe([1, 2, 3, 4, 7])
        ->and(CountryRules::workingDays('AE'))->toBe([1, 2, 3, 4, 5]);

    $sa = calSchool('cal-sa', 'SA');
    calYear($sa);
    calSchedule($sa);
    inSchool($sa, function () use ($sa) {
        Tenant::set($sa);
        expect(SchoolCalendar::isSchoolDay('2026-12-20'))->toBeTrue() // Sunday
            ->and(SchoolCalendar::isSchoolDay('2026-12-25'))->toBeFalse() // Friday
            ->and(SchoolCalendar::schoolDays('2026-12-21', '2026-12-27'))->toBe(['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24', '2026-12-27']);

        SchoolCalendar::saveWorkingDays([1, 2, 3, 4, 5]);
        expect(SchoolCalendar::isSchoolDay('2026-12-25'))->toBeTrue()
            ->and($sa->fresh()->setting('sis.working_days'))->toBe([1, 2, 3, 4, 5]);
    });
});

it('seeds the national and Eid dates once, marked to check', function () {
    $school = calSchool('cal-seed', 'AE');
    $year = calYear($school);

    $first = inSchool($school, fn () => SchoolCalendar::seedDefaults($year));
    $second = inSchool($school, fn () => SchoolCalendar::seedDefaults($year));

    $rows = inSchool($school, fn () => CalendarDay::where('name_en', 'UAE National Day')->orderBy('date')->get());
    expect($first)->toBe(8)
        ->and($second)->toBe(0)
        ->and($rows)->toHaveCount(2)
        ->and($rows[0]->date->toDateString())->toBe('2026-12-02')
        ->and($rows[0]->verify_note)->toBe('check_with_school')
        ->and(inSchool($school, fn () => CalendarDay::where('verify_note', 'approx')->count()))->toBe(6);
});

it('rejects a non-default schedule with no range, periods that overlap, and a range outside the year', function () {
    $school = calSchool('cal-reject');
    $year = calYear($school);

    inSchool($school, function () use ($school, $year) {
        Tenant::set($school);
        expect(fn () => SchoolCalendar::saveSchedule([
            'name_en' => 'Ramadan', 'kind' => 'ramadan', 'campus_id' => null, 'is_default' => false,
            'effective_from' => null, 'effective_to' => null,
            'periods' => [['name' => 'P', 'name_ar' => null, 'starts_at' => '09:00', 'ends_at' => '10:00', 'is_break' => false]],
        ]))->toThrow(ValidationException::class);

        expect(fn () => SchoolCalendar::saveSchedule([
            'name_en' => 'Overlap', 'kind' => 'normal', 'campus_id' => null, 'is_default' => true,
            'periods' => [
                ['name' => 'A', 'name_ar' => null, 'starts_at' => '07:30', 'ends_at' => '08:30', 'is_break' => false],
                ['name' => 'B', 'name_ar' => null, 'starts_at' => '08:15', 'ends_at' => '09:00', 'is_break' => false],
            ],
        ]))->toThrow(ValidationException::class);

        expect(fn () => SchoolCalendar::addDays([
            'academic_year_id' => $year->id, 'starts_on' => '2025-01-01', 'ends_on' => '2025-01-03',
            'type' => 'holiday', 'name_en' => 'Old', 'name_ar' => null, 'campus_id' => null, 'bell_schedule_id' => null,
        ]))->toThrow(ValidationException::class);
    });
});

it('adds a holiday range once per date and updates instead of duplicating', function () {
    $school = calSchool('cal-range');
    $year = calYear($school);

    $data = [
        'academic_year_id' => $year->id, 'starts_on' => '2026-11-02', 'ends_on' => '2026-11-04',
        'type' => 'holiday', 'name_en' => 'Break', 'name_ar' => 'إجازة', 'campus_id' => null, 'bell_schedule_id' => null,
    ];
    inSchool($school, fn () => SchoolCalendar::addDays($data));
    inSchool($school, fn () => SchoolCalendar::addDays(array_merge($data, ['type' => 'half_day', 'name_en' => 'Short'])));

    $rows = inSchool($school, fn () => CalendarDay::orderBy('date')->get());
    expect($rows)->toHaveCount(3)
        ->and($rows->first()->type)->toBe('half_day')
        ->and($rows->first()->name_en)->toBe('Short');
});

it('loads the setup demo once, even when run twice', function () {
    $school = calSchool('cal-demo', 'AE');
    AcademicYear::withoutGlobalScopes()->create([
        'school_id' => $school->id, 'campus_id' => null, 'name' => '2026-2027',
        'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30', 'status' => 'active', 'is_demo' => true,
    ]);

    SisDemo::load($school);
    SisDemo::load($school);

    $schedules = inSchool($school, fn () => BellSchedule::where('is_demo', true)->count());
    $periods = inSchool($school, fn () => \App\Models\Sis\Period::where('is_demo', true)->count());
    expect($schedules)->toBe(2)
        ->and($periods)->toBe(8 + 6)
        ->and(inSchool($school, fn () => BellSchedule::where('is_default', true)->value('name_en')))->toBe('Standard day');
});

it('serves the calendar to a registrar, refuses a teacher, and returns 404 with SIS off', function () {
    $on = calSchool('cal-pages', 'AE', true);
    $off = calSchool('cal-off', 'AE', false);
    $year = calYear($on);
    calSchedule($on);
    $registrar = staffIn($on, 'Registrar');
    $teacher = staffIn($on, 'Teacher');

    $this->actingAs($registrar)->withSession(['school_id' => $on->id])
        ->get('/sis/setup/calendar?month=2026-12')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Sis/Setup/Calendar', false)->where('tab', 'calendar')->has('weeks'));
    $this->actingAs($registrar)->withSession(['school_id' => $on->id])
        ->get('/sis/setup/calendar?tab=schedules')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Sis/Setup/Calendar', false)->where('tab', 'schedules')->has('schedules'));
    $this->actingAs($registrar)->withSession(['school_id' => $on->id])
        ->post('/sis/setup/calendar/days', [
            'academic_year_id' => $year->id, 'starts_on' => '2026-12-28', 'ends_on' => '2026-12-29',
            'type' => 'holiday', 'name_en' => 'Winter break',
        ])->assertRedirect();
    expect(inSchool($on, fn () => CalendarDay::count()))->toBe(2);

    $this->actingAs($teacher)->withSession(['school_id' => $on->id])->get('/sis/setup/calendar')->assertForbidden();
    $this->actingAs(staffIn($off, 'Registrar'))->withSession(['school_id' => $off->id])->get('/sis/setup/calendar')->assertNotFound();
});
