<?php

namespace App\Console\Commands;

use App\Services\CalendarSync;
use Illuminate\Console\Command;

/** Catch-up sync for staff calendars, and renewal of their push subscriptions. Runs every 15 minutes. */
class SyncCalendars extends Command
{
    protected $signature = 'calendar:sync';

    protected $description = 'Pull staff calendar changes and renew push subscriptions';

    public function handle(): int
    {
        $events = CalendarSync::runAll();
        $this->info("Calendar sync: {$events} events read.");

        return self::SUCCESS;
    }
}
