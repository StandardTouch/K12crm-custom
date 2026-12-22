<?php

namespace App\Notifications\Sis;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The attendance office's daily list count of registers nobody took. */
class RegistersNotTaken extends Notification
{
    use Queueable;

    public function __construct(public readonly string $date, public readonly int $count) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('sis_attendance.not_taken_subject', ['date' => $this->date]))
            ->line(__('sis_attendance.not_taken_line', ['count' => $this->count, 'date' => $this->date]));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'sis.registers_not_taken',
            'date' => $this->date,
            'count' => $this->count,
            'message' => __('sis_attendance.not_taken_line', ['count' => $this->count, 'date' => $this->date]),
            'path' => '/attendance?date='.$this->date,
        ];
    }
}
