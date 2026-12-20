<?php

namespace App\Console\Commands;

use App\Services\Sis\Notices;
use App\Services\Sis\Sis;
use Illuminate\Console\Command;

/** Sends scheduled notices that are due, for each school with SIS on. */
class SisSendNotices extends Command
{
    protected $signature = 'sis:send-notices';

    protected $description = 'Send scheduled SIS notices that are due.';

    public function handle(): int
    {
        $sent = 0;
        Sis::forEachEnabledSchool(function () use (&$sent) {
            $sent += Notices::sendDue();
        });
        $this->info("Sent {$sent} scheduled notice(s).");

        return self::SUCCESS;
    }
}
