<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * The staff invitation email. Deliberately not queued: it is sent in the request, so a failure is caught
 * and the inviter is shown the link instead.
 */
class StaffInviteNotification extends Notification
{
    public function __construct(
        public string $schoolName,
        public string $link,
        public Carbon $expires,
        public ?string $inviterName,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('staff.mailSubject', ['school' => $this->schoolName]))
            ->line(__('staff.mailIntro', ['school' => $this->schoolName, 'inviter' => $this->inviterName ?? __('staff.mailTeam')]))
            ->action(__('staff.mailAction'), $this->link)
            ->line(__('staff.mailExpiry', ['date' => $this->expires->format('Y-m-d')]));
    }
}
