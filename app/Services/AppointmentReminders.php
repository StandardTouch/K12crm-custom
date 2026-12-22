<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Application;
use App\Models\Family;
use App\Models\Inquiry;
use Carbon\Carbon;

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
                ->whereIn('subject_type', [(new Application)->getMorphClass(), (new Inquiry)->getMorphClass()])
                ->whereBetween('starts_at', [$from, $to])->get();

            foreach ($appointments as $appointment) {
                $sent += self::remind($appointment, $label);
            }
        }

        return $sent;
    }

    private static function remind(Appointment $appointment, string $label): int
    {
        $contact = AppointmentConfirmations::contactFor($appointment, 'appointment.reminder');
        if (! $contact) {
            return 0;
        }
        $message = MessageTemplates::render('appointment.reminder', AppointmentConfirmations::values($appointment, $contact));

        $key = "appt:{$appointment->id}:{$label}";
        $sent = Messaging::send($contact['channel'], $contact['subject'], $contact['to'], $message['subject'], $message['body'], $key.':'.$contact['channel'], purpose: Messaging::TRANSACTIONAL);

        return $sent ? 1 : 0;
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
