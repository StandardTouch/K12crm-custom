<?php

namespace App\Services;

use App\Models\Offer;
use App\Models\OfferStatusHistory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Offer expiry and reminders. A reminder goes once per offer per day (3 days and 1 day before expiry),
 * and an offer past its date is marked Expired once, which closes the application and frees the seat.
 * Both run daily from the scheduler. Every status change goes through transition(), which writes history.
 */
class Offers
{
    public const REMINDER_DAYS = [3, 1];

    /** Statuses of an offer that is still in play. An application has at most one. */
    public const OPEN = ['Pending approval', 'Draft', 'Sent'];

    public static function transition(Offer $offer, string $to, ?int $userId, ?string $reason = null, array $extra = []): Offer
    {
        $from = $offer->status;
        $offer->update(array_merge(['status' => $to], $extra));
        OfferStatusHistory::create(['offer_id' => $offer->id, 'user_id' => $userId, 'from_status' => $from, 'to_status' => $to, 'reason' => $reason]);

        return $offer;
    }

    /** Expires a sent offer: closes the application (system actor) and frees the seat. */
    public static function expireOne(Offer $offer): bool
    {
        if ($offer->status !== 'Sent') {
            return false;
        }

        DB::transaction(function () use ($offer) {
            self::transition($offer, 'Expired', null, __('admissions.offers.reason_expired'));
            $app = $offer->application;
            if (!$app || $app->stage !== 'Offer Sent') {
                return;
            }
            try {
                Pipeline::move($app, 'Closed', null, __('admissions.offers.reason_expired'), system: true);
            } catch (ValidationException) {
                Activities::log($app, 'system', __('admissions.offers.expired_stage_kept'), null);
                Seats::releaseFor($app);
            }
        });

        return true;
    }

    /** @return int number of offers marked expired */
    public static function expireDue(?Carbon $today = null): int
    {
        $today ??= now()->startOfDay();
        $n = 0;
        $due = Offer::where('status', 'Sent')->whereNotNull('expires_on')->whereDate('expires_on', '<', $today->toDateString())->get();
        foreach ($due as $offer) {
            $n += self::expireOne($offer) ? 1 : 0;
        }

        return $n;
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
