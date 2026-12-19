<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Application;
use App\Models\Family;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * Reminders for booked visits, tours and interviews: 24 hours and 2 hours before. Each reminder goes
 * once per appointment per window (the idempotency key), so the 15-minute run can repeat safely.
 */
class AppointmentReminders
{
    /** hours before the start => label used in the idempotency key */
    public const WINDOWS = [24 => '24h', 2 => '2h'];

    /** How wide each window is: runs every 15 minutes, so 20 minutes covers a run that starts late. */
    public const BAND_MINUTES = 20;

    /** @return int reminders sent */
    public static function run(?Carbon $now = null): int
    {
        $now = ($now ?? now())->copy();
        $sent = 0;

        foreach (self::WINDOWS as $hours => $label) {
            $from = $now->copy()->addHours($hours);
            $to = $from->copy()->addMinutes(self::BAND_MINUTES);
            $appointments = Appointment::where('status', 'Booked')
                ->where('subject_type', (new Application)->getMorphClass())
                ->whereBetween('starts_at', [$from, $to])->get();

            foreach ($appointments as $appointment) {
                $application = Application::with('family', 'student')->find($appointment->subject_id);
                if (! $application?->family) {
                    continue;
                }
                $sent += self::remindFamily($appointment, $application, $application->family, $label);
            }
        }

        return $sent;
    }

    private static function remindFamily(Appointment $appointment, Application $application, Family $family, string $label): int
    {
        $when = $appointment->starts_at->copy()->setTimezone(Tenant::school()->timezone)->format('D d M Y, H:i');
        $ics = URL::temporarySignedRoute('appointments.calendar', now()->addDays(7), [
            'school' => Tenant::school()->slug, 'appointment' => $appointment->id,
        ]);
        $body = "Reminder: {$appointment->title} for {$application->student->fullName()} is on {$when}.\n\n"
            ."Add it to your calendar: {$ics}\n\n"
            .'To move it, reply to this message and we will find another time.';
        $subject = 'Reminder: '.$appointment->title;
        $key = "appt:{$appointment->id}:{$label}";

        $channel = self::channelFor($family);
        $to = $channel === 'email' ? $family->primary_email : $family->primary_phone;
        if (! $to) {
            return 0;
        }
        $message = Messaging::send($channel, $application, $to, $subject, $body, $key.':'.$channel);

        return $message ? 1 : 0;
    }

    /** The family's choice, else WhatsApp when there is a phone number, else email. */
    public static function channelFor(Family $family): string
    {
        $pref = $family->preferred_channel;
        if (in_array($pref, ['whatsapp', 'sms'], true) && $family->primary_phone) {
            return $pref;
        }
        if ($pref === 'email' && $family->primary_email) {
            return 'email';
        }

        return $family->primary_phone ? 'whatsapp' : 'email';
    }
}
