<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\BankReconciliation;
use App\Support\Tenant;
use Illuminate\Console\Command;

/** Daily: tries to match open bank lines to unpaid invoices, school by school. */
class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'Match open bank lines to unpaid invoices';

    public function handle(): int
    {
        School::withoutGlobalScopes()->where('crm_enabled', true)->get()->each(function (School $school) {
            Tenant::set($school);
            BankReconciliation::autoMatchAll();
            Tenant::set(null);
        });

        return self::SUCCESS;
    }
}
