<?php

namespace App\Services;

use App\Models\Application;
use App\Models\School;
use App\Models\SeatCapacity;
use App\Models\SeatReservation;
use App\Models\Section;
use App\Models\WaitlistEntry;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
            $cap = self::capFor($app, true);

            if (!$cap) {
                return ['ok' => false, 'reason' => __('admissions.seats.no_capacity')];
            }

            $existing = SeatReservation::where('application_id', $app->id)->where('status', 'Active')
                ->where('expires_at', '>', now())->lockForUpdate()->first();
            if ($existing) {
                return ['ok' => false, 'reason' => __('admissions.seats.already_reserved', ['date' => $existing->expires_at->format('d M Y')])];
            }

            if ($cap->availableSeats() <= 0) {
                return ['ok' => false, 'reason' => __('admissions.seats.full'), 'waitlist' => true];
            }

            SeatReservation::create([
                'application_id' => $app->id,
                'seat_capacity_id' => $cap->id,
                'expires_at' => now()->addDays($days),
            ]);

            return ['ok' => true, 'reason' => __('admissions.seats.reserved', ['days' => $days])];
        });
    }

    /**
     * One waitlist place per application. Null when the grade has no capacity set.
     *
     * @return array{entry: WaitlistEntry, created: bool}|null
     */
    public static function addToWaitlist(Application $app): ?array
    {
        return DB::transaction(function () use ($app) {
            $cap = self::capFor($app, true);
            if (!$cap) {
                return null;
            }

            $existing = WaitlistEntry::where('application_id', $app->id)->whereIn('status', ['Waiting', 'Offered'])->first();
            if ($existing) {
                return ['entry' => $existing, 'created' => false];
            }

            $position = (int) WaitlistEntry::where('seat_capacity_id', $cap->id)->where('status', 'Waiting')->max('position') + 1;

            return ['entry' => WaitlistEntry::create([
                'application_id' => $app->id,
                'seat_capacity_id' => $cap->id,
                'position' => $position,
            ]), 'created' => true];
        });
    }

    /**
     * Uses up a seat on enrolment. A section enrolment is already counted on the section, so
     * only a grade without sections adds to the capacity row. A full grade is refused unless a
     * seat was reserved for this applicant.
     */
    public static function consumeOnEnrol(Application $app, bool $placedInSection): void
    {
        DB::transaction(function () use ($app, $placedInSection) {
            $cap = self::capFor($app, true);
            $reserved = SeatReservation::where('application_id', $app->id)->where('status', 'Active')->where('expires_at', '>', now())->exists();
            if (!$placedInSection && $cap) {
                if (!$reserved && $cap->availableSeats() <= 0) {
                    throw ValidationException::withMessages(['seat' => __('admissions_flow.grade_full')]);
                }
                $cap->increment('enrolled');
            }
            SeatReservation::where('application_id', $app->id)->where('status', 'Active')->update(['status' => 'Converted']);
            WaitlistEntry::where('application_id', $app->id)->whereIn('status', ['Waiting', 'Offered'])->update(['status' => 'Removed']);
            Activities::log($app, 'system', __($cap ? 'admissions_flow.seat_used' : 'admissions_flow.seat_no_capacity', [], 'en'));
        });
    }

    /** Gives the place back when an enrolled student withdraws. Counters never go below zero. */
    public static function releaseEnrolment(Application $app): ?SeatCapacity
    {
        return DB::transaction(function () use ($app) {
            $cap = self::capFor($app, true);
            if ($app->section_id) {
                Section::whereKey($app->section_id)->where('enrolled', '>', 0)->decrement('enrolled');
                $app->update(['section_id' => null]);
            } elseif ($cap) {
                SeatCapacity::whereKey($cap->id)->where('enrolled', '>', 0)->decrement('enrolled');
            }
            Activities::log($app, 'system', __('admissions_flow.seat_released', [], 'en'));

            return $cap;
        });
    }

    /** Frees what an application holds when it ends, and tells the next waiting family. */
    public static function releaseFor(Application $app, string $status = 'Released', bool $removeWaitlist = true): void
    {
        $capIds = SeatReservation::where('application_id', $app->id)->where('status', 'Active')->pluck('seat_capacity_id')->unique();
        SeatReservation::where('application_id', $app->id)->where('status', 'Active')->update(['status' => $status]);
        if ($removeWaitlist) {
            WaitlistEntry::where('application_id', $app->id)->whereIn('status', ['Waiting', 'Offered'])->update(['status' => 'Removed']);
        }
        foreach ($capIds as $id) {
            if ($cap = SeatCapacity::find($id)) {
                self::notifyWaitlistIfSeatFree($cap);
            }
        }
    }

    /** Releases expired reservations in the current school and moves the waitlist. */
    public static function releaseExpired(): int
    {
        $expired = SeatReservation::where('status', 'Active')->where('expires_at', '<=', now())->get();
        foreach ($expired as $r) {
            $r->update(['status' => 'Expired']);
        }
        foreach ($expired->pluck('seat_capacity_id')->unique() as $id) {
            if ($cap = SeatCapacity::find($id)) {
                self::notifyWaitlistIfSeatFree($cap);
            }
        }

        return $expired->count();
    }

    /** Run by the scheduler: each school in its own context, so messages carry the right school. */
    public static function releaseExpiredForAllSchools(): int
    {
        $previous = Tenant::school();
        $total = 0;
        try {
            foreach (School::withoutGlobalScopes()->where('crm_enabled', true)->get() as $school) {
                Tenant::set($school);
                $total += self::releaseExpired();
            }
        } finally {
            Tenant::set($previous);
        }

        return $total;
    }

    private static function capFor(Application $app, bool $lock = false): ?SeatCapacity
    {
        return SeatCapacity::where('campus_id', $app->campus_id)
            ->where('grade_id', $app->grade_id)
            ->where('academic_year', $app->academic_year)
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->first();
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
