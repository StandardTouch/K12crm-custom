<?php

namespace App\Console\Commands;

use App\Services\Alerts\AlertCheck;
use Illuminate\Console\Command;

class CheckAlerts extends Command
{
    protected $signature = 'alerts:check';

    protected $description = 'Open and close school alerts for failed sends, failed AI calls and idle schools';

    public function handle(): int
    {
        $counts = AlertCheck::run();
        $this->info("Opened {$counts['opened']}, closed {$counts['closed']}.");

        return self::SUCCESS;
    }
}
