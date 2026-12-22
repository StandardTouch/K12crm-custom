<?php

namespace App\Notifications;

use App\Models\School;
use App\Services\PlatformMail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells someone with an existing account that they are now an administrator of another school. */
class AddedToSchoolNotification extends Notification
{
    public function __construct(public readonly School $school)
    {
    }

    public function via(object $notifiable): array
    {
        return PlatformMail::canSend() ? ['database', 'mail'] : ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'school.added',
            'school_id' => $this->school->id,
            'message' => __('platform.addedToSchool', ['school' => $this->school->name]),
            'detail' => __('platform.addedToSchoolDetail'),
            'path' => '/',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return PlatformMail::apply((new MailMessage)
            ->subject(__('platform.addedToSchool', ['school' => $this->school->name]))
            ->line(__('platform.addedToSchoolDetail'))
            ->action(__('platform.addedToSchoolOpen'), url('/')));
    }
}
