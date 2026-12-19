<?php

namespace App\Services\AiSales;

use App\Models\Inquiry;
use App\Models\LeadForecast;
use App\Support\Tenant;
use Illuminate\Support\Collection;

/**
 * Checks the forecast against what happened. Each day every open lead gets one snapshot of its tier and
 * probability. Once a snapshot is older than the school's horizon, it is settled: enrolled or not. Tiers are then
 * judged on the tier they had at the time, not the lead's state today.
 *
 * Limitation: "enrolled" uses the lead's last update as the enrolment date, as the first backtest did.
 */
class ForecastAccuracy
{
    /** Below this many settled snapshots, rates are not shown as a basis for decisions. */
    public const MIN_SAMPLE = 200;

    /** One snapshot per open lead per day. Returns how many were taken. */
    public static function snapshotOpenLeads(): int
    {
        $taken = 0;
        Inquiry::whereNotIn('status', ['Enrolled', 'Lost'])->orderBy('id')->chunkById(300, function ($leads) use (&$taken) {
            foreach ($leads as $lead) {
                $done = LeadForecast::where('inquiry_id', $lead->id)->where('computed_at', '>=', now()->startOfDay())->exists();
                if (!$done) {
                    Forecast::compute($lead);
                    $taken++;
                }
            }
        });

        return $taken;
    }

    /** Records the outcome of snapshots whose horizon has passed. Returns how many were settled. */
    public static function settle(): int
    {
        $horizon = Forecast::horizon();
        $settled = 0;
        LeadForecast::whereNull('outcome')->where('computed_at', '<=', now()->subDays($horizon))
            ->with('inquiry:id,status,updated_at')->orderBy('id')->chunkById(500, function ($snapshots) use ($horizon, &$settled) {
                foreach ($snapshots as $snapshot) {
                    $lead = $snapshot->inquiry;
                    if (!$lead) {
                        continue;
                    }
                    $won = $lead->status === 'Enrolled' && $lead->updated_at->lte($snapshot->computed_at->copy()->addDays($horizon));
                    $snapshot->update(['outcome' => $won ? 'enrolled' : 'not_enrolled']);
                    $settled++;
                }
            });

        return $settled;
    }

    /**
     * Per tier: settled snapshots, enrolled, the actual rate, and the average probability the forecast gave.
     * Rates are only returned when the school has enough settled snapshots.
     */
    public static function report(): array
    {
        $settled = LeadForecast::where('school_id', Tenant::id())->whereNotNull('outcome')->get(['tier', 'probability', 'outcome']);
        $total = $settled->count();

        $rows = $settled->groupBy('tier')->map(function (Collection $group, string $tier) use ($total) {
            $count = $group->count();
            $enrolled = $group->where('outcome', 'enrolled')->count();

            return [
                'tier' => $tier,
                'snapshots' => $count,
                'enrolled' => $enrolled,
                'actual_rate' => $count ? round($enrolled / $count * 100, 1) : null,
                'forecast_rate' => $group->whereNotNull('probability')->count()
                    ? round($group->whereNotNull('probability')->avg('probability'), 1) : null,
            ];
        })->values()->sortBy(fn ($r) => array_search($r['tier'], ['Hot', 'Warm', 'Cool', 'Cold', 'Unknown'], true))->values()->all();

        return [
            'settled' => $total,
            'min_sample' => self::MIN_SAMPLE,
            'enough' => $total >= self::MIN_SAMPLE,
            'horizon_days' => Forecast::horizon(),
            'rows' => $rows,
        ];
    }
}
