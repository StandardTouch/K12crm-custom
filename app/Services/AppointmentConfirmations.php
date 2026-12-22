<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Appointment;
use App\Models\Family;
use App\Models\Inquiry;
use App\Models\Message;
use App\Support\Tenant;
use Illuminate\Support\Facades\URL;

/** Tells the family that a tour, interview or assessment is booked. */
class AppointmentConfirmations
{
    /** @return array{channel: string, to: string, subject: \Illuminate\Database\Eloquent\Model, family: Family, student_name: string, language: string}|null */
    public static function contactFor(Appointment $a, string $template = 'appointment.booked'): ?array
    {
        if ($a->subject_type === (new Application)->getMorphClass()) {
            $subject = Application::with('family', 'student')->find($a->subject_id);
            $family = $subject?->family;
            $student = $subject?->student?->fullName();
        } elseif ($a->subject_type === (new Inquiry)->getMorphClass()) {
            $subject = Inquiry::find($a->subject_id);
            $family = $subject ? ($subject->family ?? new Family([
                'name' => $subject->parent_name, 'primary_phone' => $subject->phone,
                'primary_email' => $subject->email, 'preferred_language' => $subject->language,
            ])) : null;
            $student = $subject?->child_name;
        } else {
            return null;
        }
        if (! $family) {
            return null;
        }

        $channel = MessageTemplates::channelFor($template, AppointmentReminders::channelFor($family), $family);
        $to = $channel === 'email' ? $family->primary_email : $family->primary_phone;
        if (! $to) {
            return null;
        }

        return [
            'channel' => $channel, 'to' => $to, 'subject' => $subject, 'family' => $family,
            'student_name' => (string) $student, 'language' => $family->preferred_language === 'ar' ? 'ar' : 'en',
        ];
    }

    /** The merge values shared by confirmations and reminders. */
    public static function values(Appointment $a, array $contact): array
    {
        return [
            'appointment.title' => $a->title,
            'appointment.when' => $a->starts_at->copy()->setTimezone(Tenant::school()->timezone)->format('D d M Y, H:i'),
            'appointment.calendar_link' => URL::temporarySignedRoute('appointments.calendar', now()->addDays(7), [
                'school' => Tenant::school()->slug, 'appointment' => $a->id,
            ]),
            'student.name' => $contact['student_name'],
            'family.name' => $contact['family']->name,
            'school.name' => Tenant::school()->name,
        ];
    }

    public static function send(Appointment $a): ?Message
    {
        $c = self::contactFor($a);
        if (! $c) {
            return null;
        }
        $values = self::values($a, $c);
        $m = MessageTemplates::render('appointment.booked', $values, [$c['language']]);
        if ($m['subject'] === '') {
            $m = MessageTemplates::render('appointment.booked', $values, ['en']);
        }

        // The key is per appointment and channel, so a retry never sends twice.
        return Messaging::send($c['channel'], $c['subject'], $c['to'], $m['subject'], $m['body'], 'appt-booked:'.$a->id.':'.$c['channel'], purpose: Messaging::TRANSACTIONAL);
    }
}
