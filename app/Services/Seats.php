<?php

namespace App\Services;

use App\Models\Application;
use App\Models\SeatCapacity;
use App\Models\SeatReservation;
use App\Models\WaitlistEntry;
use Illuminate\Support\Facades\DB;

/**
 * Seat reservations, expiry and waitlist.
 */
class Seats
{
    public const RESERVATION_DAYS = 7;

    /** Reserve a seat for an accepted applicant. Blocks when full and offers the waitlist. */
    public static function reserve(Application $app, int $days = self::RESERVATION_DAYS): array
    {
        return DB::transaction(function () use ($app, $days) {
            $cap = SeatCapacity::where('campus_id', $app->campus_id)
                ->where('grade_id', $app->grade_id)
                ->where('academic_year', $app->academic_year)
                ->lockForUpdate()->first();

            if (!$cap) {
                return ['ok' => false, 'reason' => 'No seat capacity set for this grade and campus.'];
            }

            if ($cap->availableSeats() <= 0) {
                return ['ok' => false, 'reason' => 'This grade is full.', 'waitlist' => true];
            }

            SeatReservation::create([
                'application_id' => $app->id,
                'seat_capacity_id' => $cap->id,
                'expires_at' => now()->addDays($days),
            ]);

            return ['ok' => true, 'reason' => 'Seat reserved for '.$days.' days.'];
        });
    }

    public static function addToWaitlist(Application $app): WaitlistEntry
    {
        $cap = SeatCapacity::where('campus_id', $app->campus_id)->where('grade_id', $app->grade_id)
            ->where('academic_year', $app->academic_year)->firstOrFail();

        $position = (int) WaitlistEntry::where('seat_capacity_id', $cap->id)->where('status', 'Waiting')->max('position') + 1;

        return WaitlistEntry::create([
            'application_id' => $app->id,
            'seat_capacity_id' => $cap->id,
            'position' => $position,
        ]);
    }

    /** Releases expired reservations. Run by the scheduler. */
    public static function releaseExpired(): int
    {
        $expired = SeatReservation::where('status', 'Active')->where('expires_at', '<=', now())->get();
        foreach ($expired as $r) {
            $r->update(['status' => 'Expired']);
        }

        return $expired->count();
    }

    /** When a seat frees up, the first waiting applicant is notified. */
    public static function notifyWaitlistIfSeatFree(SeatCapacity $cap): ?WaitlistEntry
    {
        if ($cap->availableSeats() <= 0) {
            return null;
        }

        $next = WaitlistEntry::where('seat_capacity_id', $cap->id)->where('status', 'Waiting')->orderBy('position')->first();
        if ($next) {
            $next->update(['status' => 'Offered']);
            $app = $next->application;
            $family = $app->family;
            if ($family?->primary_email) {
                $m = MessageTemplates::forRecipient('admissions.seat.available', ['family.name' => $family->name, 'student.name' => $app->student?->fullName() ?? '', 'application.ref' => $app->ref_no], $family);
                Messaging::send('email', $app, $family->primary_email, $m['subject'], $m['body'], 'waitlist:'.$next->id, purpose: Messaging::TRANSACTIONAL);
            }
        }

        return $next;
    }
}
