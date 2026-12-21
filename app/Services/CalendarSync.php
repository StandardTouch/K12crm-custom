<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\CalendarBusyBlock;
use App\Models\CalendarConnection;
use App\Models\CalendarEventLink;
use App\Models\School;
use App\Services\Calendars\CalendarApi;
use App\Support\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Two-way sync between the CRM and staff calendars.
 *
 * Tours, interviews, assessments and open days booked with a staff member are pushed to that person's calendar. Changes made in
 * the calendar come back: a deleted event cancels the booking, a moved event moves it, and other events
 * become busy blocks that stop the same time being booked. Push notifications trigger a sync at once,
 * and a 15-minute run catches anything missed.
 */
class CalendarSync
{
    /** Set while applying changes from a calendar, so they do not bounce back out. */
    public static bool $suppressed = false;

    public const PUSHED_TYPES = ['tour', 'interview', 'assessment', 'open_day'];

    public static function push(Appointment $appointment): void
    {
        if (self::$suppressed) {
            return;
        }
        $linked = CalendarEventLink::where('appointment_id', $appointment->id)->get();
        $pushable = in_array($appointment->type, self::PUSHED_TYPES, true) && $appointment->status !== 'Cancelled';
        $connections = $pushable && $appointment->assignee_id
            ? CalendarConnection::where('user_id', $appointment->assignee_id)->where('status', 'Connected')->get()
            : collect();

        // Links to calendars that no longer apply (cancelled, reassigned or wrong type) are removed.
        foreach ($linked as $link) {
            if ($connections->contains('id', $link->calendar_connection_id)) {
                continue;
            }
            self::removeLink($link);
        }

        foreach ($connections as $conn) {
            try {
                $link = $linked->firstWhere('calendar_connection_id', $conn->id);
                $fingerprint = self::fingerprint($appointment);
                if ($link && $link->fingerprint === $fingerprint) {
                    continue;
                }
                $externalId = CalendarApi::save($conn, $link?->external_id, self::payload($appointment));
                if ($link) {
                    $link->update(['fingerprint' => $fingerprint]);
                } else {
                    CalendarEventLink::create([
                        'appointment_id' => $appointment->id, 'calendar_connection_id' => $conn->id,
                        'external_id' => $externalId, 'fingerprint' => $fingerprint,
                    ]);
                }
            } catch (Throwable $e) {
                self::fail($conn, $e);
            }
        }
    }

    /** The appointment was deleted: take its events off the calendars. */
    public static function remove(Appointment $appointment): void
    {
        if (self::$suppressed) {
            return;
        }
        CalendarEventLink::where('appointment_id', $appointment->id)->get()->each(fn (CalendarEventLink $link) => self::removeLink($link));
    }

    /** Whether the person has a busy block (from their own calendar) that overlaps the time. */
    public static function busy(?int $userId, CarbonInterface $start, CarbonInterface $end): bool
    {
        if (!$userId) {
            return false;
        }
        $connections = CalendarConnection::where('user_id', $userId)->pluck('id');

        return CalendarBusyBlock::whereIn('calendar_connection_id', $connections)
            ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists();
    }

    /** Applies the changes for one connection. Runs inside that connection's school. */
    public static function pullConnection(CalendarConnection $conn): int
    {
        $changes = CalendarApi::changes($conn);
        foreach ($changes['events'] as $event) {
            self::apply($conn, $event);
        }
        CalendarBusyBlock::where('calendar_connection_id', $conn->id)->where('ends_at', '<', now()->subDay())->delete();
        $conn->update(['cursor' => $changes['cursor'], 'last_synced_at' => now(), 'last_error' => null, 'status' => 'Connected']);

        return count($changes['events']);
    }

    /** The 15-minute job: every connection is pulled, and subscriptions that run out soon are renewed. */
    public static function runAll(): int
    {
        $count = 0;
        CalendarConnection::withoutGlobalScopes()->where('status', 'Connected')
            ->whereIn('school_id', School::where('crm_enabled', true)->select('id'))
            ->get()->each(function (CalendarConnection $conn) use (&$count) {
            self::inSchool($conn->school_id, function () use ($conn, &$count) {
                try {
                    $count += self::pullConnection($conn);
                    self::renewIfNeeded($conn);
                } catch (Throwable $e) {
                    self::fail($conn, $e);
                }
            });
        });

        return $count;
    }

    /** Runs one connection now, for a push notification. */
    public static function syncNow(CalendarConnection $conn): void
    {
        self::inSchool($conn->school_id, function () use ($conn) {
            try {
                self::pullConnection($conn);
            } catch (Throwable $e) {
                self::fail($conn, $e);
            }
        });
    }

    /** Runs a callback as if the request belonged to this school, then puts the previous school back. */
    public static function inSchool(int $schoolId, callable $fn): mixed
    {
        $previous = Tenant::school();
        $school = School::findOrFail($schoolId);
        Tenant::set($school);
        try {
            return $fn();
        } finally {
            $previous ? Tenant::set($previous) : Tenant::clear();
        }
    }

    public static function renewIfNeeded(CalendarConnection $conn): void
    {
        $due = !$conn->subscription_expires_at || $conn->subscription_expires_at->lt(now()->addDay());
        if (!$due || !CalendarApi::configured($conn->provider)) {
            return;
        }
        $secret = (string) CalendarApi::config()['webhook_secret'];
        if ($secret === '') {
            return;
        }
        try {
            $sub = CalendarApi::subscribe($conn, $secret);
            $conn->update(['subscription_id' => $sub['id'], 'subscription_expires_at' => $sub['expires']]);
        } catch (Throwable $e) {
            self::fail($conn, $e);
        }
    }

    private static function apply(CalendarConnection $conn, array $event): void
    {
        // The app keeps times in its own zone. Provider times are UTC instants, so they are converted before saving.
        $zone = config('app.timezone');
        $event['start'] = $event['start']?->setTimezone($zone);
        $event['end'] = $event['end']?->setTimezone($zone);
        $link = CalendarEventLink::where('calendar_connection_id', $conn->id)->where('external_id', $event['id'])->first();

        if ($link) {
            $appointment = Appointment::find($link->appointment_id);
            if (!$appointment) {
                $link->delete();

                return;
            }
            if ($event['deleted']) {
                if ($appointment->status === 'Booked') {
                    self::quietly(fn () => $appointment->update(['status' => 'Cancelled']));
                    if ($appointment->subject) {
                        Activities::log($appointment->subject, 'system', 'Cancelled: removed from the calendar of '.$conn->user?->name.'.');
                    }
                }
                $link->delete();

                return;
            }
            if ($event['start'] && $event['end'] && (!$appointment->starts_at->equalTo($event['start']) || !$appointment->ends_at->equalTo($event['end']))) {
                self::quietly(fn () => $appointment->update(['starts_at' => $event['start'], 'ends_at' => $event['end']]));
                $link->update(['fingerprint' => null]); // the next push writes the same times back, so the two agree
            }

            return;
        }

        if ($event['deleted'] || $event['free'] || !$event['start'] || !$event['end']) {
            CalendarBusyBlock::where('calendar_connection_id', $conn->id)->where('external_id', $event['id'])->delete();

            return;
        }
        CalendarBusyBlock::updateOrCreate(
            ['calendar_connection_id' => $conn->id, 'external_id' => $event['id']],
            ['starts_at' => $event['start'], 'ends_at' => $event['end']],
        );
    }

    private static function removeLink(CalendarEventLink $link): void
    {
        $conn = CalendarConnection::find($link->calendar_connection_id);
        try {
            if ($conn) {
                CalendarApi::remove($conn, $link->external_id);
            }
        } catch (Throwable $e) {
            self::fail($conn, $e);
        }
        $link->delete();
    }

    private static function payload(Appointment $appointment): array
    {
        $appointment->loadMissing('campus');

        return [
            'title' => $appointment->title,
            'start' => $appointment->starts_at,
            'end' => $appointment->ends_at,
            'location' => $appointment->campus?->name ?? '',
            'description' => 'Booked in the school CRM ('.ucfirst(str_replace('_', ' ', $appointment->type)).').',
        ];
    }

    private static function fingerprint(Appointment $appointment): string
    {
        return sha1(implode('|', [
            $appointment->title, $appointment->starts_at->utc()->toIso8601String(), $appointment->ends_at->utc()->toIso8601String(),
            $appointment->campus?->name, $appointment->status,
        ]));
    }

    private static function quietly(callable $fn): void
    {
        self::$suppressed = true;
        try {
            $fn();
        } finally {
            self::$suppressed = false;
        }
    }

    private static function fail(?CalendarConnection $conn, Throwable $e): void
    {
        Log::warning('Calendar sync: '.$e->getMessage());
        $conn?->update(['last_error' => Str::limit($e->getMessage(), 500)]);
    }
}
