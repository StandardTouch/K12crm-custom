<?php

namespace App\Console\Commands;

use App\Models\Sis\AttendanceRegister;
use App\Notifications\Sis\RegisterOverdue;
use App\Services\Sis\AttendanceSchemes;
use App\Services\Sis\SchoolCalendar;
use App\Services\Sis\Sis;
use Illuminate\Console\Command;

/**
 * Flags open registers past their cut-off as overdue and tells the teachers who own them, once each.
 * Only schools with SIS on, and only on days the campus is open.
 */
class SisAttendanceOverdue extends Command
{
    protected $signature = 'sis:attendance-overdue';

    protected $description = 'Flag open attendance registers past their cut-off and notify their teachers (once each).';

    public function handle(): int
    {
        $flagged = 0;

        Sis::forEachEnabledSchool(function () use (&$flagged) {
            $today = now(AttendanceSchemes::timezone())->toDateString();

            AttendanceRegister::with(['section:id,campus_id', 'classGroup:id,campus_id', 'period'])
                ->where('status', 'open')
                ->whereNull('overdue_flagged_at')
                ->whereDate('date', '<=', $today)
                ->get()
                ->each(function (AttendanceRegister $register) use (&$flagged) {
                    $campusId = $register->section?->campus_id ?? $register->classGroup?->campus_id;
                    if (! SchoolCalendar::isSchoolDay($register->date, $campusId) || ! AttendanceSchemes::isOverdue($register)) {
                        return;
                    }

                    $register->forceFill(['overdue_flagged_at' => now()])->save();
                    $flagged++;
                    AttendanceSchemes::teachersFor($register)->each(fn ($teacher) => $teacher->notify(new RegisterOverdue($register)));
                });
        });

        $this->info("Flagged {$flagged} overdue register(s).");

        return self::SUCCESS;
    }
}
