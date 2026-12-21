<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\PaymentReminders;
use App\Support\Tenant;
use Illuminate\Console\Command;

/** Daily: payment reminders for unpaid invoices, school by school. */
class RemindPayments extends Command
{
    protected $signature = 'payments:remind';

    protected $description = 'Send payment reminders (3 days before, on the due date, 7 days after)';

    public function handle(): int
    {
        School::withoutGlobalScopes()->where('crm_enabled', true)->get()->each(function (School $school) {
            Tenant::set($school);
            PaymentReminders::run();
            Tenant::set(null);
        });

        return self::SUCCESS;
    }
}
