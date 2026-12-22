<?php

namespace App\Notifications;

use App\Models\Offer;
use App\Support\Tenant;
use Illuminate\Notifications\Notification;

/** In-app only: tells approvers an offer is waiting. */
class OfferAwaitingApproval extends Notification
{
    public function __construct(private Offer $offer) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $app = $this->offer->application;

        return [
            'kind' => 'admissions.offer_pending',
            'application_id' => $app->id,
            'school_id' => Tenant::id(),
            'message' => __('admissions_flow.notify_offer', ['ref' => $app->ref_no, 'student' => $app->student->fullName()], $notifiable->locale ?? 'en'),
            'path' => '/approvals',
        ];
    }
}
