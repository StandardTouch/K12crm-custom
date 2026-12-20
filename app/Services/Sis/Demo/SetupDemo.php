<?php

namespace App\Services\Sis\Demo;

use App\Models\School;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\AuthorityProfile;
use App\Models\Sis\BellSchedule;
use App\Models\Sis\GradingScheme;
use App\Models\Sis\Period;
use App\Services\Sis\Grading;
use App\Services\Sis\SchoolCalendar;

/**
 * Demo setup: a normal day and a Ramadan day (bell schedules), national and Eid dates for 2026-27, grading
 * schemes and authority profiles by country. Al-Basma (AE) gets GCSE and the early years rubric with KHDA;
 * other demo schools (SA) get the percentage and standards schemes with Noor and Madares.
 */
class SetupDemo implements SisDemoPart
{
    public function order(): int
    {
        return 15;
    }

    public function load(School $school): void
    {
        $default = $this->schedule('Standard day', 'يوم دراسي عادي', 'normal', null, true, [
            ['Period 1', 'الحصة 1', '07:30', '08:25', false],
            ['Period 2', 'الحصة 2', '08:25', '09:20', false],
            ['Period 3', 'الحصة 3', '09:20', '10:15', false],
            ['Break', 'استراحة', '10:15', '10:50', true],
            ['Period 4', 'الحصة 4', '10:50', '11:45', false],
            ['Period 5', 'الحصة 5', '11:45', '12:40', false],
            ['Period 6', 'الحصة 6', '12:40', '13:35', false],
            ['Period 7', 'الحصة 7', '13:35', '14:30', false],
        ]);

        $this->schedule('Ramadan day', 'يوم رمضان', 'ramadan', ['2027-02-08', '2027-03-09'], false, [
            ['Period 1', 'الحصة 1', '09:00', '09:40', false],
            ['Period 2', 'الحصة 2', '09:40', '10:20', false],
            ['Period 3', 'الحصة 3', '10:20', '11:00', false],
            ['Break', 'استراحة', '11:00', '11:40', true],
            ['Period 4', 'الحصة 4', '11:40', '12:20', false],
            ['Period 5', 'الحصة 5', '12:20', '13:00', false],
        ]);

        $year = AcademicYear::where('name', '2026-2027')->whereNull('campus_id')->first();
        if ($year) {
            SchoolCalendar::seedDefaults($year, true);
        }

        $presets = $school->country === 'AE' ? ['uk_gcse', 'early_years'] : ['percentage', 'standards_1_4'];
        foreach ($presets as $preset) {
            $exists = GradingScheme::where('preset', $preset)->where('is_demo', true)->exists();
            if (! $exists) {
                $def = Grading::PRESETS[$preset];
                GradingScheme::create([
                    'school_id' => $school->id, 'name' => $def['name'], 'preset' => $preset, 'type' => $def['type'],
                    'bands' => $def['bands'], 'rounding_decimals' => $def['rounding_decimals'],
                    'rounding_mode' => $def['rounding_mode'], 'pass_mark' => $def['pass_mark'],
                    'version' => 1, 'is_active' => true, 'is_demo' => true,
                ]);
            }
        }

        $authorities = $school->country === 'AE' ? ['khda'] : ['noor', 'madares'];
        foreach ($authorities as $authority) {
            $exists = AuthorityProfile::where('authority', $authority)->where('is_demo', true)->exists();
            if (! $exists) {
                AuthorityProfile::create([
                    'school_id' => $school->id, 'campus_id' => null, 'country' => $school->country,
                    'authority' => $authority, 'format_version' => 'unverified', 'effective_from' => '2026-09-01',
                    'is_active' => true, 'is_demo' => true,
                ]);
            }
        }
    }

    /**
     * Creates a schedule with its periods once. Rows are matched by name, so a second run changes nothing.
     *
     * @param  ?array{0: string, 1: string}  $range
     * @param  list<array{0: string, 1: string, 2: string, 3: string, 4: bool}>  $periods
     */
    private function schedule(string $nameEn, string $nameAr, string $kind, ?array $range, bool $isDefault, array $periods): BellSchedule
    {
        $schedule = BellSchedule::where('name_en', $nameEn)->where('is_demo', true)->first();
        if ($schedule) {
            return $schedule;
        }

        $schedule = BellSchedule::create([
            'name_en' => $nameEn, 'name_ar' => $nameAr, 'kind' => $kind, 'campus_id' => null,
            'effective_from' => $range[0] ?? null, 'effective_to' => $range[1] ?? null,
            'is_default' => $isDefault, 'is_demo' => true,
        ]);
        foreach ($periods as $i => [$name, $nameArP, $start, $end, $isBreak]) {
            Period::create([
                'bell_schedule_id' => $schedule->id, 'name' => $name, 'name_ar' => $nameArP,
                'starts_at' => $start, 'ends_at' => $end, 'sort' => $i + 1, 'is_break' => $isBreak, 'is_demo' => true,
            ]);
        }

        return $schedule;
    }
}
