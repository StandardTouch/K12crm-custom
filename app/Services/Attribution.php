<?php

namespace App\Services;

use App\Models\Inquiry;
use App\Models\Touchpoint;
use Illuminate\Support\Collection;

/**
 * Marketing attribution. Each contact with a family records a touchpoint (source and campaign).
 * Enrolment credit is split across a family's touches by one of four models:
 *   first  - all credit to the first touch
 *   last   - all credit to the last touch
 *   linear - equal credit to every touch
 *   position - 40% first, 40% last, 20% shared by the middle touches (single touch: 100%)
 */
class Attribution
{
    public const MODELS = ['first', 'last', 'linear', 'position'];

    public static function record(Inquiry $inquiry, string $source, ?string $campaign = null): Touchpoint
    {
        return Touchpoint::create([
            'inquiry_id' => $inquiry->id, 'source' => $source, 'campaign' => $campaign, 'touched_at' => now(),
        ]);
    }

    /**
     * Credit per source for an inquiry set. $enrolled is the set of inquiry ids that enrolled.
     * @return array<string, float> source => credit (inquiries touched and enrolment share)
     */
    public static function credit(Collection $touchesByInquiry, Collection $enrolled, string $model): array
    {
        $out = [];
        foreach ($touchesByInquiry as $inquiryId => $touches) {
            $touches = $touches->sortBy('touched_at')->values();
            $n = $touches->count();
            if ($n === 0) {
                continue;
            }
            $weights = self::weights($n, $model);
            if (!$enrolled->contains($inquiryId)) {
                continue;
            }
            $won = 1.0;
            foreach ($touches as $i => $touch) {
                if ($weights[$i] <= 0) {
                    continue;
                }
                $out[$touch->source] = ($out[$touch->source] ?? 0) + $weights[$i] * $won;
            }
        }

        return $out;
    }

    /** @return float[] weight per touch in time order, adding to 1.0 */
    public static function weights(int $n, string $model): array
    {
        if ($n === 1) {
            return [1.0];
        }

        return match ($model) {
            'first' => array_map(fn ($i) => $i === 0 ? 1.0 : 0.0, range(0, $n - 1)),
            'last' => array_map(fn ($i) => $i === $n - 1 ? 1.0 : 0.0, range(0, $n - 1)),
            'linear' => array_fill(0, $n, 1 / $n),
            'position' => $n === 2
                ? [0.5, 0.5]
                : array_map(fn ($i) => match (true) {
                    $i === 0, $i === $n - 1 => 0.4,
                    default => 0.2 / ($n - 2),
                }, range(0, $n - 1)),
            default => throw new \InvalidArgumentException('Unknown attribution model '.$model),
        };
    }
}
