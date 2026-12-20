<?php

namespace App\Services\Sis;

use App\Models\Campus;
use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\Period;
use App\Models\User;
use App\Services\Sis\SchoolCalendar;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

/**
 * How a campus takes attendance (daily, AM and PM, or per period) and when a register counts as overdue.
 * Settings live on the school: sis.attendance.scheme.{campus_id}, sis.attendance.cutoff.{day|am|pm} (HH:MM,
 * school local) and sis.attendance.cutoff_after_period (minutes). Defaults: day and am 09:30, pm 13:30, 30 min.
 */
class AttendanceSchemes
{
    public const SCHEMES = ['daily', 'am_pm', 'period'];

    public const DEFAULT_SCHEME = 'daily';

    public const DEFAULT_CUTOFFS = ['day' => '09:30', 'am' => '09:30', 'pm' => '13:30'];

    public const DEFAULT_AFTER_PERIOD = 30;

    /** The scheme for a campus. Campus ids that have no setting use the daily scheme. */
    public static function forCampus(?int $campusId): string
    {
        $school = Tenant::school();
        $value = $campusId === null ? null : $school?->setting('sis.attendance.scheme.'.$campusId);

        return in_array($value, self::SCHEMES, true) ? $value : self::DEFAULT_SCHEME;
    }

    /** Saves the scheme for a campus on the current school. */
    public static function setForCampus(Campus $campus, string $scheme): void
    {
        abort_unless(in_array($scheme, self::SCHEMES, true), 422);
        $school = Tenant::school();
        $settings = $school->settings ?? [];
        data_set($settings, 'sis.attendance.scheme.'.$campus->id, $scheme);
        $school->forceFill(['settings' => $settings])->save();
    }

    /** Sessions a register can be opened for under a scheme (period registers are keyed by period id). */
    public static function sessionsFor(string $scheme): array
    {
        return match ($scheme) {
            'am_pm' => ['am', 'pm'],
            'period' => [],
            default => ['day'],
        };
    }

    /** The session key for a period register, e.g. p12. */
    public static function periodSession(Period $period): string
    {
        return 'p'.$period->id;
    }

    /** Whether a session key is a per-period one. */
    public static function isPeriodSession(string $session): bool
    {
        return (bool) preg_match('/^p\d+$/', $session);
    }

    public static function timezone(): string
    {
        return Tenant::school()?->timezone ?: 'UTC';
    }

    /**
     * When a register becomes overdue, in school local time. Day and AM use their cut-off, PM its own,
     * and a period register is due a number of minutes after the period ends.
     */
    public static function cutoffAt(AttendanceRegister $register): ?Carbon
    {
        $tz = self::timezone();
        $date = $register->date->copy()->setTimezone($tz)->startOfDay();

        if (self::isPeriodSession($register->session)) {
            $period = $register->period ?? Period::find($register->period_id);
            if (! $period) {
                return null;
            }
            $minutes = (int) (Tenant::school()?->setting('sis.attendance.cutoff_after_period') ?? self::DEFAULT_AFTER_PERIOD);

            return Carbon::parse($date->toDateString().' '.$period->ends_at, $tz)->addMinutes($minutes);
        }

        $key = $register->session === 'day' ? 'day' : ($register->session === 'pm' ? 'pm' : 'am');
        $time = (string) (Tenant::school()?->setting('sis.attendance.cutoff.'.$key) ?? self::DEFAULT_CUTOFFS[$key]);

        return Carbon::parse($date->toDateString().' '.$time, $tz);
    }

    /** Is this open register past its cut-off right now? */
    public static function isOverdue(AttendanceRegister $register, ?Carbon $now = null): bool
    {
        if ($register->status !== 'open') {
            return false;
        }
        $cutoff = self::cutoffAt($register);

        return $cutoff !== null && ($now ?? Carbon::now(self::timezone()))->greaterThanOrEqualTo($cutoff);
    }

    /**
     * The class group and period pairs a teacher may take on a date. Uses the timetable (lane A) when it
     * exists; otherwise the teacher's class groups crossed with the day's teaching periods, to pick from.
     *
     * @return list<array{class_group_id: int, class_group: string, period_id: int, period: string, starts: string, ends: string}>
     */
    public static function periodChoices(User $user, Carbon $date, ?int $campusId = null): array
    {
        $groups = \App\Models\Sis\ClassGroup::query()
            ->whereIn('id', \App\Models\Sis\StaffAssignment::where('user_id', $user->id)->onDate($date->toDateString())->whereNotNull('class_group_id')->pluck('class_group_id'))
            ->orderBy('name')->get()->keyBy('id');
        $periods = SchoolCalendar::periodsFor($date, $campusId)->reject(fn (Period $p) => $p->is_break)->keyBy('id');

        $pairs = [];
        if (class_exists(\App\Services\Sis\Timetable::class) && method_exists(\App\Services\Sis\Timetable::class, 'periodsForTeacher')) {
            foreach ((array) \App\Services\Sis\Timetable::periodsForTeacher($user, $date) as $row) {
                $groupId = (int) data_get($row, 'class_group_id');
                $periodId = (int) data_get($row, 'period_id');
                if ($groups->has($groupId) && $periods->has($periodId)) {
                    $pairs[] = [$groupId, $periodId];
                }
            }
        }
        if ($pairs === []) {
            foreach ($groups as $group) {
                foreach ($periods as $period) {
                    $pairs[] = [$group->id, $period->id];
                }
            }
        }

        return collect($pairs)->map(function (array $pair) use ($groups, $periods) {
            $period = $periods->get($pair[1]);

            return [
                'class_group_id' => $pair[0],
                'class_group' => $groups->get($pair[0])?->name,
                'period_id' => $pair[1],
                'period' => $period?->name,
                'starts' => substr((string) $period?->starts_at, 0, 5),
                'ends' => substr((string) $period?->ends_at, 0, 5),
            ];
        })->values()->all();
    }

    /** Teachers who own a register: the one who took it, and staff assigned to its section or group. */
    public static function teachersFor(AttendanceRegister $register): \Illuminate\Support\Collection
    {
        $ids = collect([$register->taken_by]);
        if ($register->section_id) {
            $ids = $ids->merge(\App\Models\Sis\StaffAssignment::where('section_id', $register->section_id)->onDate($register->date->toDateString())->pluck('user_id'));
        }
        if ($register->class_group_id) {
            $ids = $ids->merge(\App\Models\Sis\StaffAssignment::where('class_group_id', $register->class_group_id)->onDate($register->date->toDateString())->pluck('user_id'));
        }

        return User::whereIn('id', $ids->filter()->unique()->values())->get();
    }
}
