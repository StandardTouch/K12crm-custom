<?php

namespace App\Services;

use App\Models\Audience;
use App\Models\Inquiry;
use Illuminate\Database\Eloquent\Builder;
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
    /** @return array<string, int> */
    public static function send(MarketingCampaign $campaign, string $source, string $body, int $userId): array
    {
        return self::sendTo($campaign, Audiences::query(['source' => $source]), $body, $userId);
    }

    /** The leads or families to target, or null when there is nothing to target. Never falls back to all leads. */
    public static function queryFor(?int $audienceId, ?string $source): ?Builder
    {
        if ($audienceId) {
            $audience = Audience::find($audienceId);

            return $audience ? Audiences::forBroadcast($audience) : null;
        }

        return $source ? Audiences::query(['source' => $source]) : null;
    }

    /**
     * Sends to every lead an audience query matches. Opted-out and contactless leads are skipped.
     *
     * @return array{sent: int, not_sent: int, already_sent: int, skipped_opt_out: int, skipped_no_contact: int}
     */
    public static function sendTo(MarketingCampaign $campaign, Builder $query, string $body, int $userId): array
    {
        $optedOut = self::optedOutContacts($campaign);
        $out = ['sent' => 0, 'not_sent' => 0, 'already_sent' => 0, 'skipped_opt_out' => 0, 'skipped_no_contact' => 0];

        foreach ($query->get() as $lead) {
            [$to, $name, $key] = self::recipient($campaign, $lead);
            if (! $to) {
                $out['skipped_no_contact']++;

                continue;
            }
            if (in_array($to, $optedOut, true)) {
                $out['skipped_opt_out']++;

                continue;
            }
            $message = Messaging::send($campaign->channel, $lead, $to, $campaign->name,
                str_replace('{parent}', $name, $body), $key, $userId, purpose: Messaging::BULK);
            $out[match ($message?->status) {
                null => 'already_sent',
                'Sent' => 'sent',
                'Skipped' => 'skipped_opt_out',
                default => 'not_sent',
            }]++;
        }

        return $out;
    }

    /** The same checks as a send, with nothing sent. */
    public static function preview(MarketingCampaign $campaign, Builder $query, string $body): array
    {
        $optedOut = self::optedOutContacts($campaign);
        $out = ['recipients' => 0, 'opted_out' => 0, 'no_contact' => 0, 'already_sent' => 0, 'sample' => ''];
        $sampleName = null;

        foreach ($query->get() as $lead) {
            [$to, $name, $key] = self::recipient($campaign, $lead);
            if (! $to) {
                $out['no_contact']++;
            } elseif (in_array($to, $optedOut, true)) {
                $out['opted_out']++;
            } elseif (Message::where('idempotency_key', $key)->exists()) {
                $out['already_sent']++;
            } else {
                $out['recipients']++;
                $sampleName ??= $name;
            }
        }
        $out['sample'] = str_replace('{parent}', (string) $sampleName, $body);

        return $out;
    }

    private static function optedOutContacts(MarketingCampaign $campaign): array
    {
        return ContactPreference::whereIn('channel', ['all', $campaign->channel])->pluck('contact')->all();
    }

    /** @return array{0: ?string, 1: string, 2: string} address, name and idempotency key */
    private static function recipient(MarketingCampaign $campaign, $lead): array
    {
        // Families carry their contact on primary_phone / primary_email and their name on name.
        $isFamily = $lead instanceof \App\Models\Family;
        $phone = $isFamily ? $lead->primary_phone : $lead->phone;
        $email = $isFamily ? $lead->primary_email : $lead->email;

        return [
            $campaign->channel === 'email' ? $email : $phone,
            (string) ($isFamily ? $lead->name : $lead->parent_name),
            'campaign:'.$campaign->id.':'.($isFamily ? 'family:' : '').$lead->id,
        ];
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
