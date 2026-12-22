<?php

namespace App\Notifications\Sis;

use App\Models\Sis\ConferenceSlot;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a teacher that one of their conference slots changed. Carries no student details. */
class ConferenceBookingChanged extends Notification
{
    use Queueable;

    /** @param  string  $change  booked, cancelled or event_cancelled */
    public function __construct(private readonly ConferenceSlot $slot, private readonly string $change) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject(__('sis_families.booking_changed_subject'))->line($this->line());
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['kind' => 'sis.conference_'.$this->change, 'slot_id' => $this->slot->id, 'message' => $this->line(), 'path' => '/family-workflows'];
    }

    private function line(): string
    {
        return __('sis_families.booking_changed_line', [
            'change' => __('sis_families.change.'.$this->change),
            'when' => $this->slot->event->event_date->toDateString().' '.substr((string) $this->slot->starts_at, 0, 5),
        ]);
    }
}
