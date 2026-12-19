<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Inquiry;
use App\Models\MarketingCampaign;
use App\Models\Touchpoint;
use Illuminate\Support\Collection;

/**
 * Attribution by source and by campaign, for inquiries, applications and enrolments, under a chosen
 * model (first, last, linear or position). An application counts as converted when it was started
 * from the inquiry (applications.inquiry_id). Cost per enrolment uses the campaign's spend, matched
 * by campaign name.
 */
class AttributionReport
{
    public const MODELS = [
        'first' => 'First touch',
        'last' => 'Last touch',
        'linear' => 'Linear (equal share)',
        'position' => 'Position based (40/20/40)',
    ];

    public static function build(string $model): array
    {
        if (! array_key_exists($model, self::MODELS)) {
            $model = 'linear';
        }

        $touches = Touchpoint::all()->groupBy('inquiry_id');
        $touchedIds = $touches->keys()->map(fn ($id) => (int) $id)->values();

        $inquiryIds = Inquiry::whereIn('id', $touchedIds)->pluck('id')->values();
        $applicationIds = Application::whereIn('inquiry_id', $touchedIds)->whereNotNull('inquiry_id')->pluck('inquiry_id')->unique()->values();
        $enrolledIds = Inquiry::whereIn('id', $touchedIds)->where('status', 'Enrolled')->pluck('id')->values();

        $bySource = $touches;
        $byCampaign = $touches->map(fn (Collection $list) => $list->map(fn ($t) => (object) [
            'source' => $t->campaign ?: $t->source, 'touched_at' => $t->touched_at,
        ]));

        $sources = self::credits($bySource, $inquiryIds, $applicationIds, $enrolledIds, $model);
        $campaigns = self::credits($byCampaign, $inquiryIds, $applicationIds, $enrolledIds, $model);

        $spend = MarketingCampaign::all()->keyBy('name');

        $campaignRows = collect($campaigns)->map(function (array $row, string $name) use ($spend) {
            $spendMinor = (int) ($spend->get($name)?->spend_minor ?? 0);

            return $row + [
                'name' => $name,
                'spend_minor' => $spendMinor,
                'cost_per_enrolment_minor' => $spendMinor > 0 && $row['enrolments'] > 0 ? (int) round($spendMinor / $row['enrolments']) : null,
            ];
        })->sortByDesc('enrolments')->values()->all();

        return [
            'model' => $model,
            'models' => collect(self::MODELS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values()->all(),
            'totals' => [
                'inquiries' => $inquiryIds->count(),
                'applications' => $applicationIds->count(),
                'enrolments' => $enrolledIds->count(),
            ],
            'sources' => collect($sources)->map(fn ($row, $name) => $row + ['name' => $name])->sortByDesc('enrolments')->values()->all(),
            'campaigns' => $campaignRows,
        ];
    }

    /**
     * Credit per source (or campaign) for each of the three conversions.
     *
     * @return array<string, array{inquiries: float, applications: float, enrolments: float}>
     */
    private static function credits(Collection $touches, Collection $inquiryIds, Collection $applicationIds, Collection $enrolledIds, string $model): array
    {
        $out = [];
        foreach (['inquiries' => $inquiryIds, 'applications' => $applicationIds, 'enrolments' => $enrolledIds] as $column => $converted) {
            foreach (Attribution::credit($touches, $converted, $model) as $name => $value) {
                $out[$name][$column] = round(($out[$name][$column] ?? 0) + $value, 2);
            }
        }

        foreach ($out as $name => $row) {
            $out[$name] = $row + ['inquiries' => 0.0, 'applications' => 0.0, 'enrolments' => 0.0];
        }

        return $out;
    }
}
