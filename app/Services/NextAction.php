<?php

namespace App\Services;

use App\Models\Application;
use App\Models\User;

/**
 * Picks the one button to show on an application. It only chooses what to show: every action is
 * still checked by its own controller.
 */
class NextAction
{
    /** @return array{key: string, kind: string, url: ?string, payload: array, permission: ?string, allowed: bool}|null */
    public static function for(Application $a, User $u): ?array
    {
        $t = AdmissionStages::transitions()[$a->stage] ?? [];
        $make = fn (string $key, string $kind, ?string $url = null, ?string $permission = null, array $payload = []) => [
            'key' => $key, 'kind' => $kind, 'url' => $url, 'payload' => $payload, 'permission' => $permission,
            'allowed' => $permission === null || $u->can($permission),
        ];
        $stageMove = fn (string $key, string $to) => in_array($to, $t, true)
            ? $make($key, 'post', "/applications/{$a->id}/stage", 'applications.edit', ['stage' => $to]) : null;

        switch ($a->stage) {
            case 'Application Started':
                return $stageMove('submit', 'Application Submitted');
            case 'Application Submitted':
            case 'Documents Pending':
                return $a->documents()->where('status', 'Pending')->exists()
                    ? $make('verify_documents', 'anchor', '#documents', 'documents.edit')
                    : $stageMove('start_review', 'Under Review');
            case 'Correction requested':
            case 'Offer Sent':
                return $make('await_family', 'info');
            case 'Assessment Scheduled':
                return $stageMove('start_review', 'Under Review');
            case 'Under Review':
                return $a->reviews()->whereNotNull('recommendation')->exists()
                    ? $make('approve', 'anchor', '#decision', 'applications.approve')
                    : $make('review', 'anchor', '#reviews', 'reviews.create');
            case 'Admission Approved':
                $o = $a->offers()->first();
                if (! $o) {
                    return $make('draft_offer', 'post', "/applications/{$a->id}/offer", 'offers.create');
                }
                if ($o->status === 'Pending approval') {
                    return $make('approve_offer', 'post', "/offers/{$o->id}/approve", 'offers.approve');
                }

                return $o->status === 'Draft' && $o->approved_by && in_array('Offer Sent', $t, true)
                    ? $make('send_offer', 'post', "/offers/{$o->id}/send", 'offers.send') : null;
            case 'Offer Accepted':
            case 'Payment Pending':
                if (AdmissionsFlow::unpaidInvoices($a)->isNotEmpty()) {
                    return $make('record_payment', 'link', '/finance', 'payments.create');
                }
                // no break: nothing owed, so the next step is enrolment
            case 'Registration Pending':
                return AdmissionsFlow::pathTo($a->stage, 'Enrolled') !== null
                    ? $make('enrol', 'anchor', '#enrolment', 'applications.approve') : null;
            default:
                return null;
        }
    }
}
