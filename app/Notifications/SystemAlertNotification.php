<?php

namespace App\Notifications;

use App\Models\School;
use App\Models\SystemAlert;
use App\Services\PlatformMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a school administrator or the super admin that something at a school needs attention. */
class SystemAlertNotification extends Notification
{
    use Queueable;

    private const LABELS = [
        'email_failing' => 'Email sends are failing',
        'sms_failing' => 'SMS sends are failing',
        'whatsapp_failing' => 'WhatsApp sends are failing',
        'ai_not_working' => 'AI is not working',
        'ai_credit_low' => 'AI provider credit or key problem',
        'school_idle' => 'No staff have signed in for 7 days',
    ];

    public function __construct(private readonly SystemAlert $alert, private readonly School $school)
    {
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $label = self::LABELS[$this->alert->type] ?? $this->alert->type;

        return PlatformMail::apply((new MailMessage)
            ->subject("{$label}: {$this->school->name}")
            ->line($label.' at '.$this->school->name.'.')
            ->line((string) $this->alert->detail)
            ->action('Open notifications', url('/notifications')));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'system.alert',
            'alert_id' => $this->alert->id,
            'school_id' => $this->school->id,
            'type' => $this->alert->type,
            'message' => (self::LABELS[$this->alert->type] ?? $this->alert->type).': '.$this->school->name,
            'detail' => $this->alert->detail,
            'path' => '/notifications',
        ];
    }
}
