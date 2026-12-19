<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Rubric;
use Illuminate\Support\Collection;

/**
 * Weighted scoring for assessments. Each criterion is scored out of its max; the total is the
 * weighted average as a percentage. A reviewer must score every criterion, and each score is
 * checked against its max. Recommendations come from the pass mark, so the panel sees the reason.
 */
class Assessments
{
    /** The active rubric for the application's grade, else the school default (no grade). Null if none. */
    public static function rubricFor(Application $application): ?Rubric
    {
        return Rubric::where('is_active', true)->where('grade_id', $application->grade_id)->latest('id')->first()
            ?? Rubric::where('is_active', true)->whereNull('grade_id')->latest('id')->first();
    }

    /** @return array{percent: float, recommendation: string} */
    public static function score(Rubric $rubric, array $scores): array
    {
        $totalWeight = 0.0;
        $earned = 0.0;
        foreach ($rubric->criteria as $c) {
            $key = $c['key'];
            if (!array_key_exists($key, $scores) || !is_numeric($scores[$key])) {
                throw new \InvalidArgumentException("Missing score for {$key}.");
            }
            $value = (float) $scores[$key];
            if ($value < 0 || $value > $c['max']) {
                throw new \InvalidArgumentException("Score for {$key} must be between 0 and {$c['max']}.");
            }
            $totalWeight += $c['weight'];
            $earned += ($value / $c['max']) * $c['weight'];
        }
        $percent = $totalWeight > 0 ? round($earned / $totalWeight * 100, 1) : 0.0;

        return ['percent' => $percent, 'recommendation' => self::recommend($percent, (int) $rubric->pass_percent)];
    }

    /** Accept at or above the pass mark, Waitlist within 10 points below it, otherwise Reject. */
    public static function recommend(float $percent, int $passPercent): string
    {
        return match (true) {
            $percent >= $passPercent => 'Accept',
            $percent >= $passPercent - 10 => 'Waitlist',
            default => 'Reject',
        };
    }

    /**
     * Panel view: each criterion's average across reviewers, and the average total.
     * @param Collection<int, array{scores: array}> $reviews
     */
    public static function panel(Rubric $rubric, Collection $reviews): array
    {
        $count = $reviews->count();
        $perCriterion = [];
        foreach ($rubric->criteria as $c) {
            $values = $reviews->pluck('scores.'.$c['key'])->filter(fn ($v) => is_numeric($v));
            $perCriterion[$c['key']] = $values->count() ? round($values->avg(), 1) : null;
        }
        $totals = $reviews->map(fn ($r) => self::score($rubric, $r['scores'])['percent']);

        return [
            'reviewers' => $count,
            'criteria' => $perCriterion,
            'average_percent' => $totals->count() ? round($totals->avg(), 1) : null,
        ];
    }
}
