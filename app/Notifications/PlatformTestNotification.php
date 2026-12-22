<?php

namespace App\Notifications;

use App\Services\PlatformMail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "Send test email" on the platform email screen. */
class PlatformTestNotification extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return PlatformMail::apply((new MailMessage)
            ->subject(__('platform_email.testSubject'))
            ->line(__('platform_email.testBody')));
    }
}
