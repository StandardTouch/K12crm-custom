<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\AppointmentReminders;
use App\Support\Tenant;
use Illuminate\Console\Command;

/** Every 15 minutes: 24-hour and 2-hour reminders for booked appointments, school by school. */
class RemindAppointments extends Command
{
    protected $signature = 'appointments:remind';

    protected $description = 'Send 24-hour and 2-hour reminders for booked appointments';

    public function handle(): int
    {
        School::withoutGlobalScopes()->where('crm_enabled', true)->get()->each(function (School $school) {
            Tenant::set($school);
            AppointmentReminders::run();
            Tenant::set(null);
        });

        return self::SUCCESS;
    }
}
