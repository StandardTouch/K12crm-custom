<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\AiSales\ForecastAccuracy;
use App\Support\Tenant;
use Illuminate\Console\Command;

/** Daily: one forecast snapshot per open lead, so the accuracy check can judge it later. */
class ForecastSnapshot extends Command
{
    protected $signature = 'forecast:snapshot';

    protected $description = 'Take one forecast snapshot per open lead, per school';

    public function handle(): int
    {
        $total = 0;
        foreach (School::where('crm_enabled', true)->get() as $school) {
            Tenant::set($school);
            $total += ForecastAccuracy::snapshotOpenLeads();
        }
        Tenant::clear();
        $this->info("Forecast snapshots taken: {$total}.");

        return self::SUCCESS;
    }
}
