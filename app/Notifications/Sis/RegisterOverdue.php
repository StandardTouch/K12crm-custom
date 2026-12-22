<?php

namespace App\Notifications\Sis;

use App\Models\Sis\AttendanceRegister;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a teacher that a register is still open after its cut-off. Stored in the database and sent by email. */
class RegisterOverdue extends Notification
{
    use Queueable;

    public function __construct(private readonly AttendanceRegister $register)
    {
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('sis_attendance.overdue_subject', ['date' => $this->register->date->toDateString()]))
            ->line(__('sis_attendance.overdue_line', ['date' => $this->register->date->toDateString()]));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'sis.register_overdue',
            'school_id' => $this->register->school_id,
            'register_id' => $this->register->id,
            'date' => $this->register->date->toDateString(),
            'message' => __('sis_attendance.overdue_line', ['date' => $this->register->date->toDateString()]),
            'path' => '/attendance/registers/'.$this->register->id,
        ];
    }
}
