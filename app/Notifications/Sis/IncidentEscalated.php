<?php

namespace App\Notifications\Sis;

use App\Models\Sis\SafetyIncident;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a staff member an incident was escalated to them. Never carries the description or the student's name. */
class IncidentEscalated extends Notification
{
    use Queueable;

    public function __construct(private readonly SafetyIncident $incident) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject(__('sis_safety.escalated_subject'))->line($this->line());
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'sis.incident_escalated',
            'incident_id' => $this->incident->id,
            'type' => __('sis_safety.type.'.$this->incident->type),
            'message' => $this->line(),
            'path' => '/safety?student='.$this->incident->student_id,
        ];
    }

    private function line(): string
    {
        return __('sis_safety.escalated_line', ['type' => __('sis_safety.type.'.$this->incident->type)]);
    }
}
