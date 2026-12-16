<?php

namespace App\Console\Commands;

use App\Models\Inquiry;
use App\Models\School;
use App\Services\AiSales\Forecast;
use App\Support\Tenant;
use Illuminate\Console\Command;

/**
 * Checks whether forecast tiers separate leads that enrolled from those that did not. It never switches probabilities
 * on by itself: a school needs enough history (MIN_SAMPLE per school) and a tier that clearly beats the base rate.
 * Limitation: tiers are computed from the lead's current state, not as they were at enquiry time.
 */
class ForecastBacktest extends Command
{
    public const MIN_SAMPLE = 200;

    protected $signature = 'forecast:backtest {--school= : Only this school id} {--days=60 : Horizon in days}';

    protected $description = 'Compare forecast tiers with real enrolment outcomes, per school. Probabilities stay hidden until the sample is large enough.';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $schools = School::query()->when($this->option('school'), fn ($q, $id) => $q->whereKey($id))->get();

        foreach ($schools as $school) {
            Tenant::set($school);
            $leads = Inquiry::where('created_at', '<=', now()->subDays($days))->get();
            $this->line("{$school->name}: {$leads->count()} leads old enough to judge within {$days} days");

            if ($leads->count() < self::MIN_SAMPLE) {
                $this->warn('  Sample too small. Probabilities stay hidden for this school.');
            }

            $rows = [];
            foreach ($leads->groupBy(fn ($l) => Forecast::compute($l)->tier) as $tier => $group) {
                $won = $group->filter(fn ($l) => $l->status === 'Enrolled' && $l->updated_at->lte($l->created_at->copy()->addDays($days)))->count();
                $rows[] = [$tier, $group->count(), $won, $group->count() ? round($won / $group->count() * 100, 1).'%' : '-'];
            }
            $this->table(['Tier', 'Leads', 'Enrolled in horizon', 'Rate'], $rows);
        }

        Tenant::clear();
        $this->info('Done. Tiers are computed from current lead state, so read the rates as indicative only.');

        return self::SUCCESS;
    }
}
