<?php

namespace App\Services;

use App\Models\Application;
use App\Models\SeatCapacity;
use App\Support\Tenant;

/**
 * Forecast for the next academic year, per campus and grade:
 *   expected = students retained from the grade below + pipeline weighted by stage.
 * Retention and stage weights are defaults; a school can change them in settings later.
 * Every number is shown with its parts, so staff can see why a grade is over or under.
 */
class CapacityForecast
{
    public const RETENTION = 0.90;

    /** Share of applications in each stage that usually end up enrolled. */
    public const STAGE_WEIGHT = [
        'New Inquiry' => 0.05, 'Contacted' => 0.08, 'Follow-up' => 0.10, 'School Visit Booked' => 0.20,
        'Application Started' => 0.20, 'Application Submitted' => 0.30, 'Documents Pending' => 0.35,
        'Assessment Scheduled' => 0.45, 'Under Review' => 0.50, 'Admission Approved' => 0.70,
        'Offer Sent' => 0.60, 'Offer Accepted' => 0.90, 'Payment Pending' => 0.95,
        'Registration Pending' => 0.98, 'Enrolled' => 1.0,
    ];

    /** @return array<int, array<string, mixed>> */
    public static function forYear(int $year, ?int $schoolId = null): array
    {
        $schoolId ??= Tenant::id();
        $rows = [];

        foreach (SeatCapacity::where('school_id', $schoolId)->where('academic_year', $year)->with(['campus:id,name', 'grade:id,name,sort_order'])->get() as $cap) {
            $grade = $cap->grade;
            $below = self::previousGradeId($schoolId, $grade->sort_order, $cap->campus_id);

            $enrolledBelow = $below
                ? Application::where('school_id', $schoolId)->where('campus_id', $cap->campus_id)->where('grade_id', $below)
                    ->where('academic_year', $year - 1)->where('stage', 'Enrolled')->count()
                : 0;
            $retained = (int) round($enrolledBelow * self::RETENTION);

            $pipeline = Application::where('school_id', $schoolId)->where('campus_id', $cap->campus_id)->where('grade_id', $grade->id)
                ->where('academic_year', $year)->whereNotIn('stage', ['Enrolled'])
                ->whereNotIn('stage', AdmissionStages::endKeys())->get(['stage']);
            $weighted = round($pipeline->sum(fn ($a) => self::STAGE_WEIGHT[$a->stage] ?? 0.1), 1);

            $forecast = (int) round($retained + $weighted);
            $rows[] = [
                'campus' => $cap->campus->name, 'grade' => $grade->name, 'max_seats' => (int) $cap->max_seats,
                'retained' => $retained, 'pipeline_weighted' => $weighted, 'forecast' => $forecast,
                'status' => $forecast > $cap->max_seats ? 'Over' : ($forecast < $cap->max_seats * 0.6 ? 'Under' : 'OK'),
            ];
        }

        return $rows;
    }

    private static function previousGradeId(int $schoolId, int $sortOrder, int $campusId): ?int
    {
        return \App\Models\Grade::where('school_id', $schoolId)->where('sort_order', $sortOrder - 1)->value('id');
    }
}
