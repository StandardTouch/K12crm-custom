<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\AiSales\ForecastAccuracy;
use App\Support\Tenant;
use Illuminate\Console\Command;

/**
 * Settles the daily forecast snapshots that are older than the horizon, then shows the hit rate per tier.
 * Probabilities are only treated as usable once a school has MIN_SAMPLE settled snapshots.
 */
class ForecastBacktest extends Command
{
    protected $signature = 'forecast:backtest {--school= : Only this school id}';

    protected $description = 'Settle old forecast snapshots against enrolment outcomes and report accuracy per tier';

    public function handle(): int
    {
        $schools = School::query()->where('crm_enabled', true)->when($this->option('school'), fn ($q, $id) => $q->whereKey($id))->get();

        foreach ($schools as $school) {
            Tenant::set($school);
            $settled = ForecastAccuracy::settle();
            $report = ForecastAccuracy::report();
            $this->line("{$school->name}: {$settled} snapshots settled, {$report['settled']} in total (horizon {$report['horizon_days']} days).");
            if (!$report['enough']) {
                $this->warn('  Sample too small. Probabilities stay hidden for this school.');
            }
            $this->table(['Tier', 'Snapshots', 'Enrolled', 'Actual rate %', 'Forecast avg %'], array_map(
                fn ($r) => [$r['tier'], $r['snapshots'], $r['enrolled'], $r['actual_rate'] ?? '-', $r['forecast_rate'] ?? '-'],
                $report['rows'],
            ));
        }

        Tenant::clear();

        return self::SUCCESS;
    }
}
