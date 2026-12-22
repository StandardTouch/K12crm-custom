<?php

namespace App\Services;

use App\Models\Inquiry;
use Carbon\Carbon;

/**
 * Response times and overdue rules for inquiries.
 *
 * Working time skips the weekend days and counts whole hours of the rest of the day. The weekend comes from
 * the school's country (UAE Saturday and Sunday, others Friday and Saturday) unless set in Settings > Response times. "Follow-up days" are calendar days, so a weekend still counts toward them.
 */
class ResponseTime
{
    public const DEFAULTS = [
        'first_reply_hours' => 4,
        'follow_up_days' => 2,
        'escalate_after_hours' => 24,
    ];

    private const DAY_CODES = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

    /** Closed statuses never go overdue. */
    public const CLOSED = ['Enrolled', 'Lost', 'Closed'];

    /** The school's rules, with defaults filled in. */
    public static function rules(): array
    {
        $school = \App\Support\Tenant::school();

        return array_merge(self::DEFAULTS, ['weekend' => \App\Support\Countries::weekend($school?->country)], $school?->setting('response', []) ?? []);
    }

    /** Working minutes between two moments. Zero or negative when $to is not after $from. */
    public static function workingMinutes(Carbon $from, Carbon $to, array $weekend): int
    {
        if ($to->lte($from)) {
            return 0;
        }
        $minutes = 0;
        $cursor = $from->copy();
        while ($cursor->lt($to)) {
            $dayEnd = $cursor->copy()->startOfDay()->addDay();
            $segmentEnd = $dayEnd->lt($to) ? $dayEnd : $to->copy();
            if (! in_array(self::DAY_CODES[$cursor->dayOfWeek], $weekend, true)) {
                $minutes += (int) $cursor->diffInMinutes($segmentEnd);
            }
            $cursor = $segmentEnd;
        }

        return $minutes;
    }

    /** The moment that is $hours working hours after $from. */
    public static function addWorkingHours(Carbon $from, float $hours, array $weekend): Carbon
    {
        $remaining = (int) round($hours * 60);
        $cursor = $from->copy();
        $guard = 0;
        while ($remaining > 0 && $guard++ < 3650) {
            $dayEnd = $cursor->copy()->startOfDay()->addDay();
            if (in_array(self::DAY_CODES[$cursor->dayOfWeek], $weekend, true)) {
                $cursor = $dayEnd;

                continue;
            }
            $available = (int) $cursor->diffInMinutes($dayEnd);
            $take = min($remaining, $available);
            $cursor = $cursor->copy()->addMinutes($take);
            $remaining -= $take;
        }

        return $cursor;
    }

    /**
     * The overdue state of one inquiry right now: null, or ['level' => first_reply|follow_up|escalated, 'due_at' => Carbon].
     */
    public static function overdue(Inquiry $inquiry, ?Carbon $now = null): ?array
    {
        if (in_array($inquiry->status, self::CLOSED, true)) {
            return null;
        }
        $now ??= now();
        $rules = self::rules();
        $weekend = $rules['weekend'];

        if (! $inquiry->first_response_at) {
            $due = self::addWorkingHours($inquiry->created_at, (float) $rules['first_reply_hours'], $weekend);
            if ($now->lt($due)) {
                return null;
            }
            $escalateAt = self::addWorkingHours($due, (float) $rules['escalate_after_hours'], $weekend);

            return ['level' => $now->gte($escalateAt) ? 'escalated' : 'first_reply', 'due_at' => $due];
        }

        // Follow-up: the last logged contact (or first reply) is older than the follow-up window.
        $lastTouch = $inquiry->activities()->max('created_at');
        $last = $lastTouch ? Carbon::parse($lastTouch) : $inquiry->first_response_at;
        $last = $last->gt($inquiry->first_response_at) ? $last : $inquiry->first_response_at;
        $due = $last->copy()->addDays((int) $rules['follow_up_days']);
        if ($now->lt($due)) {
            return null;
        }
        $escalateAt = self::addWorkingHours($due, (float) $rules['escalate_after_hours'], $weekend);

        return ['level' => $now->gte($escalateAt) ? 'escalated' : 'follow_up', 'due_at' => $due];
    }
}
