<?php

namespace App\Services;

use App\Models\Inquiry;
use App\Models\MarketingCampaign;
use App\Models\Message;
use App\Models\ContactPreference;
use Illuminate\Support\Facades\DB;

/**
 * Campaign broadcasts to an audience of leads (by source). Opted-out contacts are skipped.
 * Each recipient gets one message per campaign: the idempotency key stops a resend from doubling.
 */
class Broadcasts
{
    /** @return array{sent: int, skipped_opt_out: int, skipped_no_contact: int} */
    public static function send(MarketingCampaign $campaign, string $source, string $body, int $userId): array
    {
        return self::sendTo($campaign, Audiences::query(['source' => $source]), $body, $userId);
    }

    /** Sends to every lead an audience query matches. Opted-out and contactless leads are skipped. */
    public static function sendTo(MarketingCampaign $campaign, \Illuminate\Database\Eloquent\Builder $query, string $body, int $userId): array
    {
        $optedOut = ContactPreference::whereIn('channel', ['all', $campaign->channel])->pluck('contact')->all();
        $leads = $query->get();
        $out = ['sent' => 0, 'skipped_opt_out' => 0, 'skipped_no_contact' => 0];

        foreach ($leads as $lead) {
            $to = $campaign->channel === 'email' ? $lead->email : $lead->phone;
            if (!$to) {
                $out['skipped_no_contact']++;
                continue;
            }
            if (in_array($to, $optedOut, true)) {
                $out['skipped_opt_out']++;
                continue;
            }
            $message = Messaging::send($campaign->channel, $lead, $to, $campaign->name,
                str_replace('{parent}', $lead->parent_name, $body), 'campaign:'.$campaign->id.':'.$lead->id, $userId);
            $out['sent'] += $message ? 1 : 0;
        }

        return $out;
    }

    /** Cost per lead and per enrolment for a campaign, based on the UTM value the campaign set. */
    public static function results(MarketingCampaign $campaign): array
    {
        $leads = Inquiry::where('utm_campaign', $campaign->name)->get();

        return [
            'leads' => $leads->count(),
            'enrolled' => $leads->where('status', 'Enrolled')->count(),
            'cost_per_lead_minor' => $leads->count() ? (int) round($campaign->spend_minor / $leads->count()) : null,
            'cost_per_enrolment_minor' => $leads->where('status', 'Enrolled')->count() ? (int) round($campaign->spend_minor / $leads->where('status', 'Enrolled')->count()) : null,
        ];
    }
}
