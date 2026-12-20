<?php

namespace App\Console\Commands;

use App\Services\Sis\AttendanceAlerts;
use App\Services\Sis\Sis;
use Illuminate\Console\Command;

/** Sends same-day absence (and, if on, late) alerts to families at each school's alert time. */
class SisAbsenceAlerts extends Command
{
    protected $signature = 'sis:absence-alerts';

    protected $description = 'Send same-day absence alerts to families, once per guardian per day, at the school alert time.';

    public function handle(): int
    {
        $total = ['absence' => 0, 'late' => 0];

        Sis::forEachEnabledSchool(function () use (&$total) {
            $sent = AttendanceAlerts::runForCurrentSchool();
            $total['absence'] += $sent['absence'];
            $total['late'] += $sent['late'];
        });

        $this->info("Sent {$total['absence']} absence and {$total['late']} late alert(s).");

        return self::SUCCESS;
    }
}
