<?php

namespace App\Notifications;

use App\Models\Application;
use App\Support\Tenant;
use Illuminate\Notifications\Notification;

/** In-app only: tells a reviewer an application is waiting for them. */
class ReviewerAssigned extends Notification
{
    public function __construct(private Application $application) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'admissions.reviewer_assigned',
            'application_id' => $this->application->id,
            'school_id' => Tenant::id(),
            'message' => __('admissions_flow.notify_reviewer', [
                'ref' => $this->application->ref_no, 'student' => $this->application->student->fullName(),
            ], $notifiable->locale ?? 'en'),
            'path' => '/reviews/mine',
        ];
    }
}
