<?php

namespace App\Console\Commands;

use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\NoticeDelivery;
use App\Notifications\Sis\RegisterOverdue;
use App\Notifications\Sis\RegistersNotTaken;
use App\Services\Sis\AttendanceSchemes;
use App\Services\Sis\SchoolCalendar;
use App\Services\Sis\Sis;
use App\Support\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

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
            $now = Carbon::now(AttendanceSchemes::timezone());
            $today = $now->toDateString();

            // Create registers nobody opened, once they are past the cut-off. Marks are not seeded.
            foreach (AttendanceSchemes::expectedRegisters($now->copy()->startOfDay()) as $e) {
                $probe = new AttendanceRegister(['date' => $today, 'session' => $e['session'], 'period_id' => $e['period_id'], 'status' => 'open']);
                if (AttendanceSchemes::isOverdue($probe, $now)) {
                    AttendanceRegister::firstOrCreate(
                        ['section_id' => $e['section_id'], 'class_group_id' => $e['class_group_id'], 'date' => $today, 'session' => $e['session']],
                        ['school_id' => Tenant::id(), 'status' => 'open', 'period_id' => $e['period_id']]
                    );
                }
            }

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

            $this->officeDigest($now);
        });

        $this->info("Flagged {$flagged} overdue register(s).");

        return self::SUCCESS;
    }

    /** One message a day to the attendance office about registers still not taken. */
    private function officeDigest(Carbon $now): void
    {
        $today = $now->toDateString();
        if (! SchoolCalendar::isSchoolDay($today) || $now->format('H:i') < (string) Tenant::school()->setting('sis.alerts.absence.time', '10:00')) {
            return;
        }
        $count = AttendanceRegister::where('status', 'open')->whereNotNull('overdue_flagged_at')->whereDate('date', $today)->count();
        if ($count === 0) {
            return;
        }

        foreach (Tenant::school()->users()->get()->filter(fn ($u) => $u->can('sis_attendance.view_all')) as $user) {
            // The marker row is the idempotency key.
            $marker = NoticeDelivery::firstOrCreate(
                ['school_id' => Tenant::id(), 'dedupe_key' => 'registers_not_taken:'.$today.':user:'.$user->id],
                ['kind' => 'attendance', 'user_id' => $user->id, 'channel' => 'portal', 'status' => 'sent']
            );
            if ($marker->wasRecentlyCreated) {
                $user->notify(new RegistersNotTaken($today, $count));
            }
        }
    }
}
