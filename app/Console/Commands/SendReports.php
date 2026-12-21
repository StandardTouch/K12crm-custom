<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\ReportSchedules;
use App\Support\Tenant;
use Illuminate\Console\Command;

/** Every 15 minutes: runs the scheduled reports that are due, school by school. */
class SendReports extends Command
{
    protected $signature = 'reports:send';

    protected $description = 'Run and send the scheduled reports that are due';

    public function handle(): int
    {
        School::withoutGlobalScopes()->where('crm_enabled', true)->get()->each(function (School $school) {
            Tenant::set($school);
            ReportSchedules::runDue();
            Tenant::set(null);
        });

        return self::SUCCESS;
    }
}
