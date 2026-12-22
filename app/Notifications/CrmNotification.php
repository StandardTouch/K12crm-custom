<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** A bell notification for CRM work. The text is translated when it is shown. */
class CrmNotification extends Notification
{
    use Queueable;

    public function __construct(public string $kind, public int $schoolId, public array $params, public ?string $path) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'crm.'.$this->kind,
            'school_id' => $this->schoolId,
            'key' => 'messaging.notify.'.$this->kind,
            'params' => $this->params,
            'path' => $this->path,
            'message' => __('messaging.notify.'.$this->kind, $this->params, 'en'),
        ];
    }
}
