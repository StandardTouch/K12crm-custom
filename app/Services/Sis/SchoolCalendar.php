<?php

namespace App\Services\Sis;

use App\Models\School;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\BellSchedule;
use App\Models\Sis\CalendarDay;
use App\Models\Sis\Period;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * School calendar: which days are school days, which bell schedule applies, and the periods of a day.
 * Other lanes call these methods, so keep the signatures. Campus rows win over whole-school rows.
 *
 * Resolution order for a date and campus:
 *  - a calendar day row sets the type (holiday = closed) and may name a bell schedule;
 *  - else a weekday outside the working week is closed;
 *  - the bell schedule is: the calendar day's schedule, else a non-default schedule whose effective range
 *    covers the date, else the default schedule.
 */
class SchoolCalendar
{
    /** National and religious dates for 2026-27, for the countries in CountryRules. Eid dates are approximate. */
    private const HOLIDAYS_2026_27 = [
        'AE' => [['2026-12-02', '2026-12-03', 'UAE National Day', 'اليوم الوطني الإماراتي', 'check_with_school']],
        'SA' => [['2026-09-23', '2026-09-23', 'Saudi National Day', 'اليوم الوطني السعودي', 'check_with_school'],
            ['2027-02-22', '2027-02-22', 'Saudi Founding Day', 'يوم التأسيس السعودي', 'check_with_school']],
        'OM' => [['2026-11-18', '2026-11-19', 'Oman National Day', 'العيد الوطني العماني', 'check_with_school']],
    ];

    /** Applies to every country in the list. */
    private const EID_2026_27 = [
        ['2027-03-09', '2027-03-11', 'Eid Al Fitr (approx)', 'عيد الفطر (تقريبي)', 'approx'],
        ['2027-05-16', '2027-05-18', 'Eid Al Adha (approx)', 'عيد الأضحى (تقريبي)', 'approx'],
    ];

    /** Whether the date is a school day at the campus (null = whole school). */
    public static function isSchoolDay(CarbonInterface|DateTimeInterface|string $date, ?int $campusId = null): bool
    {
        Sis::assertEnabled();
        $day = self::day($date);
        $row = self::dayRow($day->toDateString(), $campusId);

        if ($row) {
            return $row->type !== 'holiday';
        }

        return in_array($day->dayOfWeekIso, CountryRules::workingDaysFor(Tenant::school()), true);
    }

    /** Why the school is closed on a date (holiday name or weekend), or null on a school day. */
    public static function closedReason(CarbonInterface|DateTimeInterface|string $date, ?int $campusId = null): ?string
    {
        Sis::assertEnabled();
        $day = self::day($date);
        $row = self::dayRow($day->toDateString(), $campusId);
        if ($row && $row->type === 'holiday') {
            return (app()->getLocale() === 'ar' && $row->name_ar) ? $row->name_ar : ($row->name_en ?: __('sis_attendance.closed_holiday'));
        }
        if (! $row && ! in_array($day->dayOfWeekIso, CountryRules::workingDaysFor(Tenant::school()), true)) {
            return __('sis_attendance.closed_weekend');
        }

        return null;
    }

    /** The bell schedule for a date at a campus, or null when the school has none. */
    public static function scheduleFor(CarbonInterface|DateTimeInterface|string $date, ?int $campusId = null): ?BellSchedule
    {
        Sis::assertEnabled();
        $day = self::day($date);
        $row = self::dayRow($day->toDateString(), $campusId);

        if ($row?->bell_schedule_id) {
            $schedule = BellSchedule::find($row->bell_schedule_id);
            if ($schedule) {
                return $schedule;
            }
        }

        $ranged = BellSchedule::query()
            ->where('is_default', false)
            ->whereNotNull('effective_from')
            ->whereNotNull('effective_to')
            ->whereDate('effective_from', '<=', $day->toDateString())
            ->whereDate('effective_to', '>=', $day->toDateString())
            ->when($campusId, fn ($q) => $q->where(fn ($w) => $w->whereNull('campus_id')->orWhere('campus_id', $campusId)), fn ($q) => $q->whereNull('campus_id'))
            ->orderByRaw('campus_id IS NULL')
            ->orderByDesc('effective_from')
            ->first();
        if ($ranged) {
            return $ranged;
        }

        return BellSchedule::query()
            ->where('is_default', true)
            ->when($campusId, fn ($q) => $q->where(fn ($w) => $w->whereNull('campus_id')->orWhere('campus_id', $campusId)), fn ($q) => $q->whereNull('campus_id'))
            ->orderByRaw('campus_id IS NULL')
            ->first();
    }

    /**
     * Periods of the bell schedule for a date, in order. Empty on a closed day or when there is no schedule.
     *
     * @return Collection<int, Period>
     */
    public static function periodsFor(CarbonInterface|DateTimeInterface|string $date, ?int $campusId = null): Collection
    {
        Sis::assertEnabled();
        if (! self::isSchoolDay($date, $campusId)) {
            return collect();
        }
        $schedule = self::scheduleFor($date, $campusId);

        return $schedule ? $schedule->periods()->get() : collect();
    }

    /**
     * School days between two dates, inclusive, as Y-m-d strings.
     *
     * @return list<string>
     */
    public static function schoolDays(CarbonInterface|DateTimeInterface|string $from, CarbonInterface|DateTimeInterface|string $to, ?int $campusId = null): array
    {
        Sis::assertEnabled();
        $start = self::day($from);
        $end = self::day($to);
        if ($end->lt($start)) {
            return [];
        }

        $rows = self::rowsBetween($start->toDateString(), $end->toDateString(), $campusId);
        $working = CountryRules::workingDaysFor(Tenant::school());
        $out = [];
        for ($d = $start; $d->lte($end); $d = $d->addDay()) {
            $key = $d->toDateString();
            $row = $rows[$key] ?? null;
            $open = $row ? $row->type !== 'holiday' : in_array($d->dayOfWeekIso, $working, true);
            if ($open) {
                $out[] = $key;
            }
        }

        return $out;
    }

    /**
     * Adds the national and religious dates for an academic year, once. Only dates inside the year are added,
     * and a date that already has a row for the whole school is left alone. Returns how many rows were added.
     */
    public static function seedDefaults(AcademicYear $year, bool $isDemo = false): int
    {
        Sis::assertEnabled();
        $school = Tenant::school();
        $country = strtoupper((string) ($school?->country ?? 'AE'));

        $items = array_merge(self::HOLIDAYS_2026_27[$country] ?? [], CountryRules::known($country) ? self::EID_2026_27 : []);
        $added = 0;
        foreach ($items as [$from, $to, $nameEn, $nameAr, $note]) {
            for ($d = CarbonImmutable::parse($from); $d->lte(CarbonImmutable::parse($to)); $d = $d->addDay()) {
                if ($d->lt($year->starts_on) || $d->gt($year->ends_on)) {
                    continue;
                }
                $exists = CalendarDay::query()->where('academic_year_id', $year->id)->whereNull('campus_id')->whereDate('date', $d->toDateString())->exists();
                if ($exists) {
                    continue;
                }
                CalendarDay::create([
                    'school_id' => $year->school_id, 'academic_year_id' => $year->id, 'campus_id' => null,
                    'date' => $d->toDateString(), 'type' => 'holiday', 'name_en' => $nameEn, 'name_ar' => $nameAr,
                    'verify_note' => $note, 'is_demo' => $isDemo,
                ]);
                $added++;
            }
        }

        if ($added) {
            SisAudit::record('setup.calendar.seed', $year, null, ['added' => $added], 'ui');
        }

        return $added;
    }

    /**
     * Saves one or more calendar days over an inclusive date range. Each date gets one row per year and campus.
     * An existing row for the same date is updated.
     *
     * @param  array{academic_year_id: int, starts_on: string, ends_on: string, type: string, name_en: ?string, name_ar: ?string, campus_id: ?int, bell_schedule_id: ?int}  $data
     */
    public static function addDays(array $data): int
    {
        Sis::assertEnabled();
        $year = AcademicYear::findOrFail($data['academic_year_id']);
        $start = Carbon::parse($data['starts_on'])->startOfDay();
        $end = Carbon::parse($data['ends_on'])->startOfDay();
        if ($end->lt($start)) {
            throw ValidationException::withMessages(['ends_on' => __('sis_calendar.error_range_order')]);
        }
        if ($start->lt($year->starts_on) || $end->gt($year->ends_on)) {
            throw ValidationException::withMessages(['starts_on' => __('sis_calendar.error_outside_year')]);
        }
        if ($start->diffInDays($end) > 61) {
            throw ValidationException::withMessages(['ends_on' => __('sis_calendar.error_range_too_long')]);
        }

        $campusId = $data['campus_id'] ?? null;
        $saved = 0;
        foreach (CarbonImmutable::parse($start)->toPeriod(CarbonImmutable::parse($end)) as $d) {
            $row = CalendarDay::query()
                ->where('academic_year_id', $year->id)
                ->whereDate('date', $d->toDateString())
                ->when($campusId, fn ($q) => $q->where('campus_id', $campusId), fn ($q) => $q->whereNull('campus_id'))
                ->first() ?? new CalendarDay(['academic_year_id' => $year->id, 'date' => $d->toDateString(), 'campus_id' => $campusId]);

            $row->fill([
                'type' => $data['type'],
                'name_en' => $data['name_en'] ?? null,
                'name_ar' => $data['name_ar'] ?? null,
                'bell_schedule_id' => $data['bell_schedule_id'] ?? null,
                'verify_note' => null,
            ])->save();
            $saved++;
        }

        SisAudit::record('setup.calendar.days', $year, null, ['from' => $start->toDateString(), 'to' => $end->toDateString(), 'type' => $data['type'], 'days' => $saved, 'campus_id' => $campusId]);

        return $saved;
    }

    public static function removeDay(CalendarDay $day): void
    {
        Sis::assertEnabled();
        $before = $day->only(['date', 'type', 'name_en', 'campus_id']);
        $day->delete();
        SisAudit::record('setup.calendar.day_removed', $day, $before, null);
    }

    /**
     * Saves a bell schedule and replaces its periods. Setting is_default clears the default for the same campus
     * scope. A non-default schedule needs an effective range and is used only inside it.
     *
     * @param  array{name_en: string, name_ar: ?string, kind: string, campus_id: ?int, is_default: bool, effective_from: ?string, effective_to: ?string, periods: list<array{name: string, name_ar: ?string, starts_at: string, ends_at: string, is_break: bool}>}  $data
     */
    public static function saveSchedule(array $data, ?BellSchedule $schedule = null): BellSchedule
    {
        Sis::assertEnabled();
        $isDefault = (bool) ($data['is_default'] ?? false);
        $from = $data['effective_from'] ?? null;
        $to = $data['effective_to'] ?? null;

        if (! $isDefault && (! $from || ! $to)) {
            throw ValidationException::withMessages(['effective_from' => __('sis_calendar.error_range_needed')]);
        }
        if ($from && $to && Carbon::parse($to)->lt(Carbon::parse($from))) {
            throw ValidationException::withMessages(['effective_to' => __('sis_calendar.error_range_order')]);
        }
        self::checkPeriods($data['periods'] ?? []);

        return \Illuminate\Support\Facades\DB::transaction(function () use ($data, $schedule, $isDefault, $from, $to) {
            $campusId = $data['campus_id'] ?? null;
            $before = $schedule?->load('periods')->toArray();

            $schedule ??= new BellSchedule;
            $schedule->fill([
                'campus_id' => $campusId,
                'name_en' => $data['name_en'],
                'name_ar' => $data['name_ar'] ?? null,
                'kind' => $data['kind'],
                'effective_from' => $isDefault ? null : $from,
                'effective_to' => $isDefault ? null : $to,
                'is_default' => $isDefault,
            ])->save();

            if ($isDefault) {
                BellSchedule::query()
                    ->where('is_default', true)
                    ->where('id', '!=', $schedule->id)
                    ->when($campusId, fn ($q) => $q->where('campus_id', $campusId), fn ($q) => $q->whereNull('campus_id'))
                    ->update(['is_default' => false]);
            }

            $schedule->periods()->delete();
            foreach (array_values($data['periods'] ?? []) as $i => $p) {
                Period::create([
                    'school_id' => $schedule->school_id, 'bell_schedule_id' => $schedule->id,
                    'name' => $p['name'], 'name_ar' => $p['name_ar'] ?? null,
                    'starts_at' => $p['starts_at'], 'ends_at' => $p['ends_at'],
                    'sort' => $i + 1, 'is_break' => (bool) ($p['is_break'] ?? false),
                ]);
            }

            $schedule->load('periods');
            SisAudit::record($before ? 'setup.schedule.update' : 'setup.schedule.create', $schedule, $before, $schedule->toArray());

            return $schedule;
        });
    }

    /** Saves the school's working week (ISO weekdays) as the school setting sis.working_days. */
    public static function saveWorkingDays(array $days): array
    {
        Sis::assertEnabled();
        $school = Tenant::school();
        $days = CountryRules::normaliseDays($days);
        if ($days === []) {
            throw ValidationException::withMessages(['days' => __('sis_calendar.error_days_needed')]);
        }

        $before = $school->setting('sis.working_days');
        $settings = $school->settings ?? [];
        data_set($settings, 'sis.working_days', $days);
        $school->forceFill(['settings' => $settings])->save();
        SisAudit::record('setup.working_days', $school, ['working_days' => $before], ['working_days' => $days]);

        return $days;
    }

    /** Periods must have valid times, start before they end, and not overlap. */
    private static function checkPeriods(array $periods): void
    {
        if ($periods === []) {
            throw ValidationException::withMessages(['periods' => __('sis_calendar.error_periods_needed')]);
        }
        $previousEnd = null;
        foreach (array_values($periods) as $i => $p) {
            $start = $p['starts_at'];
            $end = $p['ends_at'];
            if ($end <= $start) {
                throw ValidationException::withMessages(["periods.$i.ends_at" => __('sis_calendar.error_period_order')]);
            }
            if ($previousEnd !== null && $start < $previousEnd) {
                throw ValidationException::withMessages(["periods.$i.starts_at" => __('sis_calendar.error_period_overlap')]);
            }
            $previousEnd = $end;
        }
    }

    /** The calendar row for a date: the campus row first, then the whole-school row. */
    private static function dayRow(string $date, ?int $campusId): ?CalendarDay
    {
        return CalendarDay::query()
            ->whereDate('date', $date)
            ->when($campusId, fn ($q) => $q->where(fn ($w) => $w->whereNull('campus_id')->orWhere('campus_id', $campusId)), fn ($q) => $q->whereNull('campus_id'))
            ->orderByRaw('campus_id IS NULL')
            ->first();
    }

    /** @return array<string, CalendarDay> by Y-m-d, campus rows winning over whole-school rows */
    private static function rowsBetween(string $from, string $to, ?int $campusId): array
    {
        /** @var EloquentCollection<int, CalendarDay> $rows */
        $rows = CalendarDay::query()
            ->whereBetween('date', [$from, $to])
            ->when($campusId, fn ($q) => $q->where(fn ($w) => $w->whereNull('campus_id')->orWhere('campus_id', $campusId)), fn ($q) => $q->whereNull('campus_id'))
            ->orderByRaw('campus_id IS NULL')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $key = $row->date->toDateString();
            $map[$key] ??= $row;
        }

        return $map;
    }

    private static function day(CarbonInterface|DateTimeInterface|string $date): CarbonImmutable
    {
        $d = $date instanceof DateTimeInterface ? CarbonImmutable::instance($date) : CarbonImmutable::parse($date);

        return $d->startOfDay();
    }
}
