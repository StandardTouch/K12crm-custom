<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\BellSchedule;
use App\Models\Sis\CalendarDay;
use App\Services\Sis\CountryRules;
use App\Services\Sis\SchoolCalendar;
use App\Services\Sis\Sis;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** SIS > Setup > Calendar: the month view with holidays, the working week, and bell schedules with periods. */
class CalendarController extends Controller
{
    public function index(Request $request)
    {
        $this->must('sis_setup.view');
        Sis::assertEnabled();

        $tab = $request->query('tab') === 'schedules' ? 'schedules' : 'calendar';
        $year = AcademicYear::find($request->query('year')) ?? Sis::currentYear() ?? AcademicYear::orderByDesc('starts_on')->first();
        $working = CountryRules::workingDaysFor(Tenant::school());
        $month = $this->monthStart($request->query('month'), $year);

        $payload = [
            'tab' => $tab,
            'year' => $year ? $this->yearPayload($year) : null,
            'month' => $month->format('Y-m'),
            'prevMonth' => $month->subMonth()->format('Y-m'),
            'nextMonth' => $month->addMonths(2)->format('Y-m'),
            'workingDays' => $working,
            'allDays' => [1, 2, 3, 4, 5, 6, 7],
            'campuses' => Campus::orderBy('name')->get(['id', 'name'])->all(),
            'canEdit' => (bool) auth('web')->user()?->can('sis_setup.edit'),
        ];

        if ($tab === 'calendar') {
            $payload += $this->monthPayload($month, $year, $working);
        } else {
            $payload += $this->schedulesPayload($request);
        }

        return Inertia::render('Sis/Setup/Calendar', $payload);
    }

    public function storeDays(Request $request)
    {
        $this->must('sis_setup.edit');
        $data = $request->validate([
            'academic_year_id' => ['required', 'integer', Rule::exists('sis_academic_years', 'id')->where('school_id', Tenant::id())],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date'],
            'type' => ['required', Rule::in(CalendarDay::TYPES)],
            'name_en' => ['required', 'string', 'max:120'],
            'name_ar' => ['nullable', 'string', 'max:120'],
            'campus_id' => ['nullable', 'integer', Rule::exists('campuses', 'id')->where('school_id', Tenant::id())],
            'bell_schedule_id' => ['nullable', 'integer', Rule::exists('sis_bell_schedules', 'id')->where('school_id', Tenant::id())],
        ]);

        $saved = SchoolCalendar::addDays($data);

        return $this->ok(__('sis_calendar.days_saved', ['count' => $saved]));
    }

    public function destroyDay(Request $request)
    {
        $this->must('sis_setup.edit');
        $day = CalendarDay::findOrFail($request->route('day'));
        SchoolCalendar::removeDay($day);

        return $this->ok(__('sis_calendar.day_removed'));
    }

    public function seed(Request $request)
    {
        $this->must('sis_setup.edit');
        $data = $request->validate([
            'academic_year_id' => ['required', 'integer', Rule::exists('sis_academic_years', 'id')->where('school_id', Tenant::id())],
        ]);
        $added = SchoolCalendar::seedDefaults(AcademicYear::findOrFail($data['academic_year_id']));

        return $this->ok(__('sis_calendar.seeded', ['count' => $added]));
    }

    public function workingDays(Request $request)
    {
        $this->must('sis_setup.edit');
        $data = $request->validate([
            'days' => ['required', 'array', 'min:1', 'max:7'],
            'days.*' => ['integer', 'between:1,7'],
        ]);
        SchoolCalendar::saveWorkingDays($data['days']);

        return $this->ok(__('sis_calendar.working_days_saved'));
    }

    public function storeSchedule(Request $request)
    {
        $this->must('sis_setup.edit');
        SchoolCalendar::saveSchedule($this->scheduleData($request));

        return $this->ok(__('sis_calendar.schedule_saved'));
    }

    public function updateSchedule(Request $request)
    {
        $this->must('sis_setup.edit');
        $schedule = BellSchedule::findOrFail($request->route('schedule'));
        SchoolCalendar::saveSchedule($this->scheduleData($request), $schedule);

        return $this->ok(__('sis_calendar.schedule_saved'));
    }

    private function scheduleData(Request $request): array
    {
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:80'],
            'name_ar' => ['nullable', 'string', 'max:80'],
            'kind' => ['required', Rule::in(BellSchedule::KINDS)],
            'campus_id' => ['nullable', 'integer', Rule::exists('campuses', 'id')->where('school_id', Tenant::id())],
            'is_default' => ['boolean'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date'],
            'periods' => ['required', 'array', 'min:1', 'max:20'],
            'periods.*.name' => ['required', 'string', 'max:60'],
            'periods.*.name_ar' => ['nullable', 'string', 'max:60'],
            'periods.*.starts_at' => ['required', 'date_format:H:i'],
            'periods.*.ends_at' => ['required', 'date_format:H:i'],
            'periods.*.is_break' => ['boolean'],
        ]);
        $data['is_default'] = $request->boolean('is_default');

        return $data;
    }

    /** The month to show: ?month=YYYY-MM, else today when it falls in the year, else the year's first month. */
    private function monthStart(?string $param, ?AcademicYear $year): Carbon
    {
        if ($param && preg_match('/^\d{4}-\d{2}$/', $param)) {
            return Carbon::createFromFormat('Y-m-d', $param.'-01')->startOfMonth();
        }
        $today = Carbon::today();
        if ($year && $today->between($year->starts_on, $year->ends_on)) {
            return $today->startOfMonth();
        }

        return $year ? $year->starts_on->copy()->startOfMonth() : $today->startOfMonth();
    }

    /** Grid of weeks for the month (weeks start on the first working day of the week: Sunday for Gulf weeks). */
    private function monthPayload(Carbon $month, ?AcademicYear $year, array $working): array
    {
        $weekStart = in_array(7, $working, true) ? 7 : 1;
        $weekEnd = $weekStart === 7 ? 6 : 7;
        $first = $month->copy()->startOfMonth();
        $last = $month->copy()->endOfMonth();

        $gridStart = $first->copy();
        while ($gridStart->dayOfWeekIso !== $weekStart) {
            $gridStart->subDay();
        }
        $gridEnd = $last->copy();
        while ($gridEnd->dayOfWeekIso !== $weekEnd) {
            $gridEnd->addDay();
        }

        $rows = $year
            ? CalendarDay::with('campus:id,name')->where('academic_year_id', $year->id)
                ->whereBetween('date', [$gridStart->toDateString(), $gridEnd->toDateString()])
                ->orderBy('date')->get()
            : collect();
        $byDate = [];
        foreach ($rows as $row) {
            $byDate[$row->date->toDateString()][] = $row;
        }

        $schoolDays = array_flip(SchoolCalendar::schoolDays($gridStart, $gridEnd));

        $weeks = [];
        $week = [];
        for ($d = $gridStart->copy(); $d->lte($gridEnd); $d->addDay()) {
            $key = $d->toDateString();
            $main = $byDate[$key][0] ?? null;
            $week[] = [
                'date' => $key,
                'day' => $d->day,
                'inMonth' => $d->month === $first->month,
                'isSchoolDay' => isset($schoolDays[$key]),
                'type' => $main?->type,
                'name_en' => $main?->name_en,
                'name_ar' => $main?->name_ar,
                'verify_note' => $main?->verify_note,
            ];
            if (count($week) === 7) {
                $weeks[] = $week;
                $week = [];
            }
        }

        return [
            'weekdays' => $weekStart === 7 ? [7, 1, 2, 3, 4, 5, 6] : [1, 2, 3, 4, 5, 6, 7],
            'weeks' => $weeks,
            'monthRows' => $rows->filter(fn ($r) => $r->date->format('Y-m') === $month->format('Y-m'))->values()->map(fn (CalendarDay $r) => [
                'id' => $r->id,
                'date' => $r->date->toDateString(),
                'type' => $r->type,
                'name_en' => $r->name_en,
                'name_ar' => $r->name_ar,
                'campus' => $r->campus?->name,
                'verify_note' => $r->verify_note,
            ])->all(),
            'scheduleOptions' => BellSchedule::orderBy('name_en')->get(['id', 'name_en', 'name_ar'])->map(fn ($s) => ['id' => $s->id, 'name' => $s->name_en])->all(),
            'typeOptions' => CalendarDay::TYPES,
        ];
    }

    private function schedulesPayload(Request $request): array
    {
        $schedules = BellSchedule::with(['periods', 'campus:id,name'])->orderByDesc('is_default')->orderBy('name_en')->get();
        $editing = null;
        $choice = $request->query('schedule');
        if ($choice === 'new') {
            $editing = [
                'id' => null, 'name_en' => '', 'name_ar' => '', 'kind' => 'normal', 'campus_id' => null,
                'is_default' => false, 'effective_from' => null, 'effective_to' => null,
                'periods' => [['name' => 'Period 1', 'name_ar' => '', 'starts_at' => '07:30', 'ends_at' => '08:25', 'is_break' => false]],
            ];
        } elseif ($choice && ($s = $schedules->firstWhere('id', (int) $choice))) {
            $editing = $this->schedulePayload($s);
        }

        return [
            'schedules' => $schedules->map(fn (BellSchedule $s) => $this->schedulePayload($s, false))->values()->all(),
            'editing' => $editing,
            'kinds' => BellSchedule::KINDS,
        ];
    }

    private function schedulePayload(BellSchedule $s, bool $withPeriods = true): array
    {
        $out = [
            'id' => $s->id,
            'name_en' => $s->name_en,
            'name_ar' => $s->name_ar,
            'kind' => $s->kind,
            'campus_id' => $s->campus_id,
            'campus' => $s->campus?->name,
            'is_default' => $s->is_default,
            'effective_from' => $s->effective_from?->toDateString(),
            'effective_to' => $s->effective_to?->toDateString(),
            'period_count' => $s->periods->count(),
        ];
        if ($withPeriods) {
            $out['periods'] = $s->periods->map(fn ($p) => [
                'name' => $p->name, 'name_ar' => $p->name_ar,
                'starts_at' => substr((string) $p->starts_at, 0, 5), 'ends_at' => substr((string) $p->ends_at, 0, 5),
                'is_break' => $p->is_break,
            ])->values()->all();
        }

        return $out;
    }

    private function yearPayload(AcademicYear $year): array
    {
        return ['id' => $year->id, 'name' => $year->name, 'starts_on' => $year->starts_on->toDateString(), 'ends_on' => $year->ends_on->toDateString()];
    }
}
