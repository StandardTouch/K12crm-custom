<?php

namespace App\Console\Commands;

use App\Models\Sis\ConferenceSlot;
use App\Services\Sis\AttendanceSchemes;
use App\Services\Sis\Notices;
use App\Services\Sis\Sis;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Reminds families of a booked parent-teacher conference the day before it. One reminder per booking. */
class SisFamilyReminders extends Command
{
    protected $signature = 'sis:family-reminders';

    protected $description = 'Remind families of parent-teacher conferences booked for tomorrow.';

    public function handle(): int
    {
        $sent = 0;
        Sis::forEachEnabledSchool(function () use (&$sent) {
            $tomorrow = Carbon::now(AttendanceSchemes::timezone())->addDay()->toDateString();
            ConferenceSlot::with(['event', 'guardian.family', 'student'])
                ->whereNotNull('booked_at')->whereNull('reminded_at')->whereNotNull('guardian_id')
                ->whereHas('event', fn ($q) => $q->whereNull('cancelled_at')->whereDate('event_date', $tomorrow))
                ->get()
                ->each(function (ConferenceSlot $slot) use (&$sent) {
                    $guardian = $slot->guardian;
                    $family = $guardian?->family;
                    $channel = $family ? Notices::alertChannel($family) : 'email';
                    if (Notices::addressFor($channel, $guardian, null) === null) {
                        $channel = 'email';
                    }
                    $body = 'Reminder: meeting about '.$slot->student?->fullName().' tomorrow at '.substr((string) $slot->starts_at, 0, 5).'.'
                        .($slot->room ? ' Room: '.$slot->room.'.' : '');
                    Notices::deliver('conference', $channel, $guardian, $slot->student_id, null, 'Conference reminder', $body, 'conference:'.$slot->id.':'.$slot->booked_at->timestamp.':reminder');
                    $slot->forceFill(['reminded_at' => now()])->save();
                    $sent++;
                });
        });
        $this->info("Sent {$sent} conference reminder(s).");

        return self::SUCCESS;
    }
}
