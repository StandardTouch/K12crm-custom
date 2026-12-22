<?php

namespace App\Notifications;

use App\Services\PlatformMail;
use Illuminate\Auth\Notifications\ResetPassword;

/** The staff and super admin password link, sent through the platform SMTP server when one is set up. */
class StaffResetPasswordNotification extends ResetPassword
{
    public function toMail($notifiable)
    {
        return PlatformMail::apply(parent::toMail($notifiable));
    }
}
