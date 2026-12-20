<?php

namespace App\Services\Sis;

/**
 * GPA-style averages from scheme points and course credits. Each row needs points and credits; rows with no
 * points or no credits are left out. Grade points come from the grading scheme band (for example 4.0 for an A).
 */
class Gpa
{
    /** Honor roll threshold on a 4.0 scale. */
    public const HONOR_ROLL = 3.5;

    /**
     * Credit-weighted average, rounded to 2 decimals. Null when no row has both points and credits.
     *
     * @param  list<array{points: ?float, credits: ?float}>  $rows
     */
    public static function weighted(array $rows): ?float
    {
        $sum = 0.0;
        $credits = 0.0;
        foreach ($rows as $row) {
            if (($row['points'] ?? null) === null || ($row['credits'] ?? null) === null || (float) $row['credits'] <= 0) {
                continue;
            }
            $sum += (float) $row['points'] * (float) $row['credits'];
            $credits += (float) $row['credits'];
        }

        return $credits > 0 ? round($sum / $credits, 2) : null;
    }

    public static function honorRoll(?float $gpa): bool
    {
        return $gpa !== null && $gpa >= self::HONOR_ROLL;
    }
}
