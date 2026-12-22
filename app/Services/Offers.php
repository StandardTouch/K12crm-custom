<?php

namespace App\Services;

use App\Models\Offer;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

/**
 * Offer expiry and reminders. A reminder goes once per offer per day (3 days and 1 day before expiry),
 * and an offer past its date is marked Expired once. Both run daily from the scheduler.
 */
class Offers
{
    public const REMINDER_DAYS = [3, 1];

    /** @return int number of offers marked expired */
    public static function expireDue(?Carbon $today = null): int
    {
        $today ??= now()->startOfDay();

        return Offer::where('status', 'Sent')->whereNotNull('expires_on')
            ->whereDate('expires_on', '<', $today->toDateString())
            ->update(['status' => 'Expired']);
    }

    /** @return int number of reminders sent */
    public static function sendReminders(?Carbon $today = null): int
    {
        $today ??= now()->startOfDay();
        $sent = 0;
        foreach (Offer::with('application.family')->where('status', 'Sent')->whereNotNull('expires_on')->get() as $offer) {
            $daysLeft = (int) $today->diffInDays(Carbon::parse($offer->expires_on)->startOfDay(), false);
            if (!in_array($daysLeft, self::REMINDER_DAYS, true)) {
                continue;
            }
            $family = $offer->application?->family;
            if (!$family?->primary_email) {
                continue;
            }
            $key = 'offer-remind:'.$offer->id.':'.$today->toDateString();
            $m = MessageTemplates::forRecipient('admissions.offer.reminder', [
                'family.name' => $family->name, 'offer.expires_on' => Carbon::parse($offer->expires_on)->format('d M Y'), 'offer.days_left' => $daysLeft,
            ], $family);
            $message = Messaging::send('email', $offer->application, $family->primary_email, $m['subject'], $m['body'], $key, null, purpose: Messaging::TRANSACTIONAL);
            $sent += $message ? 1 : 0;
            Automation::fire('offer.expiring', $offer, ['event' => $today->toDateString()]);
        }

        return $sent;
    }
}
