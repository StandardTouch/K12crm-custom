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

        $preferred = self::channelFor($family);
        $channel = MessageTemplates::channelFor('appointment.reminder', $preferred, $family);
        $to = $channel === 'email' ? $family->primary_email : $family->primary_phone;
        if (! $to) {
            return 0;
        }

        $message = MessageTemplates::render('appointment.reminder', [
            'appointment.title' => $appointment->title,
            'appointment.when' => $when,
            'appointment.calendar_link' => $ics,
            'student.name' => $application->student->fullName(),
            'family.name' => $family->name,
            'school.name' => Tenant::school()->name,
        ]);

        $key = "appt:{$appointment->id}:{$label}";
        $message = Messaging::send($channel, $application, $to, $message['subject'], $message['body'], $key.':'.$channel, purpose: Messaging::TRANSACTIONAL);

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
