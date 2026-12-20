<?php

namespace App\Services\Sis\Demo;

use App\Models\School;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\GradingPeriod;
use App\Models\Sis\Term;

/** The active 2026-2027 year with three terms and their grading periods, for each demo school. */
class YearsDemo implements SisDemoPart
{
    private const NAME = '2026-2027';

    public function order(): int
    {
        return 10;
    }

    public function load(School $school): void
    {
        $exists = AcademicYear::withoutGlobalScopes()->where('school_id', $school->id)->where('name', self::NAME)->whereNull('campus_id')->exists();
        if ($exists) {
            return;
        }

        $year = AcademicYear::create([
            'school_id' => $school->id, 'campus_id' => null, 'name' => self::NAME,
            'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30', 'status' => 'active', 'is_demo' => true,
        ]);

        $terms = [
            ['Term 1', '2026-09-01', '2026-12-17', [['Period 1A', '2026-09-01', '2026-10-31'], ['Period 1B', '2026-11-01', '2026-12-17']]],
            ['Term 2', '2027-01-04', '2027-03-31', [['Period 2A', '2027-01-04', '2027-02-14'], ['Period 2B', '2027-02-15', '2027-03-31']]],
            ['Term 3', '2027-04-18', '2027-06-30', [['Period 3A', '2027-04-18', '2027-05-31'], ['Period 3B', '2027-06-01', '2027-06-30']]],
        ];

        foreach ($terms as $i => [$name, $start, $end, $periods]) {
            $term = Term::create([
                'school_id' => $school->id, 'academic_year_id' => $year->id, 'name' => $name,
                'starts_on' => $start, 'ends_on' => $end, 'sort' => $i + 1, 'is_demo' => true,
            ]);
            foreach ($periods as $j => [$pName, $pStart, $pEnd]) {
                GradingPeriod::create([
                    'school_id' => $school->id, 'term_id' => $term->id, 'name' => $pName,
                    'starts_on' => $pStart, 'ends_on' => $pEnd, 'sort' => $j + 1, 'is_demo' => true,
                ]);
            }
        }
    }
}
