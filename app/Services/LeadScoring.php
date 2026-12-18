<?php

namespace App\Services;

use App\Models\ScoreRule;
use App\Support\Tenant;

/**
 * Scores a lead from the school's rules. A school with no rules gets the defaults, so scores
 * are unchanged until someone edits them. Every score is clamped to 0..100.
 */
class LeadScoring
{
    public static function score(array $data, string $source): int
    {
        $rules = self::rulesFor(Tenant::id());
        $total = 0;
        foreach ($rules as $rule) {
            if (self::matches($rule, $data, $source)) {
                $total += $rule->points;
            }
        }

        return max(0, min(100, $total));
    }

    /** @return \Illuminate\Support\Collection<int, ScoreRule> */
    public static function rulesFor(?int $schoolId)
    {
        $saved = ScoreRule::where('school_id', $schoolId)->where('is_active', true)->get();
        if ($saved->isNotEmpty()) {
            return $saved;
        }

        return collect(ScoreRule::DEFAULTS)->map(fn ($d) => new ScoreRule(array_merge($d, ['is_active' => true])));
    }

    private static function matches(ScoreRule $rule, array $data, string $source): bool
    {
        return match ($rule->condition) {
            'always' => true,
            'source' => strcasecmp((string) $rule->value, $source) === 0,
            'has_phone' => !empty($data['phone']),
            'has_email' => !empty($data['email']),
            'has_grade' => !empty($data['grade_id']),
            default => false,
        };
    }
}
