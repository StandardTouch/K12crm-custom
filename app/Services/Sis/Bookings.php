<?php

namespace App\Services\Sis;

use App\Models\Sis\BookableResource;
use App\Models\Sis\Booking;
use App\Models\Sis\Period;
use App\Models\Sis\TimetableSlot;
use App\Models\Sis\TimetableVersion;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SIS-40: rooms and equipment that staff book. A booking clashes with another confirmed booking of the same
 * resource at an overlapping time, and, for a resource linked to a timetable room, with a published lesson in that
 * room on that day of the cycle.
 */
class Bookings
{
    public static function saveResource(array $data, ?BookableResource $resource = null, ?User $by = null): BookableResource
    {
        Sis::assertEnabled();
        $attrs = [
            'campus_id' => (int) $data['campus_id'],
            'room_id' => $data['room_id'] ?? null,
            'name' => trim($data['name']),
            'kind' => $data['kind'] ?? 'room',
            'capacity' => $data['capacity'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];

        if ($resource) {
            $before = $resource->only(array_keys($attrs));
            $resource->update($attrs);
            SisAudit::record('bookings.resource.update', $resource, $before, $resource->only(array_keys($attrs)), 'ui', $by);

            return $resource;
        }

        $resource = BookableResource::create($attrs + ['school_id' => Tenant::id()]);
        SisAudit::record('bookings.resource.create', $resource, null, $attrs, 'ui', $by);

        return $resource;
    }

    /**
     * Books a resource for a date, either on a bell period (times come from the period) or between two times.
     * Throws a validation error that names the clash.
     */
    public static function book(BookableResource $resource, User $user, Carbon $date, array $when, string $purpose = '', ?User $by = null): Booking
    {
        Sis::assertEnabled();
        if (! $resource->is_active) {
            throw ValidationException::withMessages(['resource_id' => __('sis_bookings.errors.inactive')]);
        }

        [$start, $end, $periodId] = self::times($resource, $date, $when);
        $clash = self::clashWith($resource, $date, $start, $end);
        if ($clash) {
            throw ValidationException::withMessages(['starts_at' => $clash]);
        }

        return DB::transaction(function () use ($resource, $user, $date, $start, $end, $periodId, $purpose, $by) {
            // Lock the resource's rows so two people booking the same slot at once cannot both get it.
            BookableResource::whereKey($resource->id)->lockForUpdate()->first();
            $clash = self::clashWith($resource, $date, $start, $end);
            if ($clash) {
                throw ValidationException::withMessages(['starts_at' => $clash]);
            }

            $booking = Booking::create([
                'school_id' => $resource->school_id, 'resource_id' => $resource->id, 'user_id' => $user->id,
                'date' => $date->toDateString(), 'period_id' => $periodId, 'starts_at' => $start, 'ends_at' => $end,
                'purpose' => $purpose !== '' ? $purpose : null, 'status' => 'confirmed',
            ]);
            SisAudit::record('bookings.create', $booking, null, ['resource_id' => $resource->id, 'date' => $date->toDateString(), 'starts_at' => $start, 'ends_at' => $end], 'ui', $by ?? $user);

            return $booking;
        });
    }

    /** Cancels a booking. The row stays, so the history of the room is kept. */
    public static function cancel(Booking $booking, ?User $by = null): Booking
    {
        Sis::assertEnabled();
        if ($booking->status === 'cancelled') {
            return $booking;
        }
        $booking->update(['status' => 'cancelled']);
        SisAudit::record('bookings.cancel', $booking, ['status' => 'confirmed'], ['status' => 'cancelled'], 'ui', $by);

        return $booking;
    }

    /**
     * Bookings and lessons that touch a resource on a date (for the day column of the week view).
     *
     * @return list<array<string, mixed>>
     */
    public static function day(BookableResource $resource, Carbon $date): array
    {
        return Booking::with('user:id,name')->where('resource_id', $resource->id)->whereDate('date', $date->toDateString())
            ->where('status', 'confirmed')->orderBy('starts_at')->get()
            ->map(fn (Booking $b) => [
                'id' => $b->id, 'starts_at' => substr((string) $b->starts_at, 0, 5), 'ends_at' => substr((string) $b->ends_at, 0, 5),
                'purpose' => $b->purpose, 'user_id' => $b->user_id, 'user' => $b->user?->name,
            ])->values()->all();
    }

    /** Start and end (HH:MM:SS) and the period id, from a period or from two times. */
    private static function times(BookableResource $resource, Carbon $date, array $when): array
    {
        if (! empty($when['period_id'])) {
            $period = Period::find($when['period_id']);
            if (! $period || $period->is_break) {
                throw ValidationException::withMessages(['period_id' => __('sis_bookings.errors.period')]);
            }

            return [substr((string) $period->starts_at, 0, 8), substr((string) $period->ends_at, 0, 8), $period->id];
        }

        $start = $when['starts_at'] ?? null;
        $end = $when['ends_at'] ?? null;
        if (! $start || ! $end || $end <= $start) {
            throw ValidationException::withMessages(['ends_at' => __('sis_bookings.errors.times')]);
        }

        return [$start.':00', $end.':00', null];
    }

    /** The message for the first clash, or null when the time is free. */
    private static function clashWith(BookableResource $resource, Carbon $date, string $start, string $end): ?string
    {
        $other = Booking::where('resource_id', $resource->id)->where('status', 'confirmed')->whereDate('date', $date->toDateString())
            ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->first();
        if ($other) {
            return __('sis_bookings.errors.booked', ['purpose' => $other->purpose ?: __('sis_bookings.booked_by_someone')]);
        }

        if (! $resource->room_id) {
            return null;
        }

        $versions = TimetableVersion::coveringDate($date->toDateString())->where('campus_id', $resource->campus_id)->get();
        foreach ($versions as $version) {
            $day = Timetable::cycleDay($date, $version);
            if ($day === null) {
                continue;
            }
            $lesson = TimetableSlot::with('period', 'classGroup')->where('version_id', $version->id)->where('day', $day)
                ->where(fn ($q) => $q->where('room_id', $resource->room_id)->orWhereJsonContains('extra_room_ids', $resource->room_id))
                ->get()
                ->first(fn (TimetableSlot $s) => $s->period && (substr((string) $s->period->starts_at, 0, 8) < $end) && (substr((string) $s->period->ends_at, 0, 8) > $start));
            if ($lesson) {
                return __('sis_bookings.errors.lesson', ['class' => $lesson->classGroup?->name ?? '-']);
            }
        }

        return null;
    }
}
