<?php

namespace App\Services;

use App\Models\Inquiry;
use App\Models\MarketingCampaign;
use Illuminate\Support\Facades\Hash;

/**
 * Leads taken at an exhibition or open day on a kiosk tablet. Each lead is tagged with the event,
 * and a resend from the same device (same client_ref) never creates a second lead.
 */
class EventCapture
{
    public static function openEvent(string $code): ?MarketingCampaign
    {
        return MarketingCampaign::where('type', 'event')->where('event_code', $code)->whereNull('closed_at')->first();
    }

    /** @return array{inquiry: Inquiry, duplicate: bool} */
    public static function capture(MarketingCampaign $event, array $data, ?string $clientRef = null): array
    {
        if ($clientRef) {
            $sent = Inquiry::where('client_ref', $clientRef)->first();
            if ($sent) {
                return ['inquiry' => $sent, 'duplicate' => true];
            }
        }

        $result = Inquiries::create(array_merge($data, [
            'utm_campaign' => $event->name,
        ]), 'open day');

        if (!$result['duplicate']) {
            if ($clientRef) {
                $result['inquiry']->update(['client_ref' => $clientRef]);
            }
            Activities::log($result['inquiry'], 'system', 'Captured at '.$event->name.'.', null);
        }

        return $result;
    }

    public static function setPin(MarketingCampaign $event, string $pin): void
    {
        $event->update(['pin_hash' => Hash::make($pin)]);
    }

    public static function checkPin(MarketingCampaign $event, ?string $pin): bool
    {
        return $pin !== null && $event->pin_hash !== null && Hash::check($pin, $event->pin_hash);
    }

    public static function code(string $name): string
    {
        $base = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name) ?: 'event');

        return trim(substr($base, 0, 30), '-').'-'.substr(bin2hex(random_bytes(2)), 0, 4);
    }

    public static function leadCount(MarketingCampaign $event): int
    {
        return Inquiry::where('utm_campaign', $event->name)->where('source', 'open day')->count();
    }
}
