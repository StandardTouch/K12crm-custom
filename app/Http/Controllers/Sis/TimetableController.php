<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\Room;
use App\Models\Sis\TimetableSlot;
use App\Models\Sis\TimetableVersion;
use App\Services\Sis\SchoolCalendar;
use App\Services\Sis\Sis;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\Structure;
use App\Services\Sis\Timetable;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** SIS > Timetable: the grid (class, teacher or room view), versions, CSV import, cover and the tools page. */
class TimetableController extends Controller
{
    private const VIEWS = ['class', 'teacher', 'room'];

    public function index(Request $request)
    {
        $this->must('sis_timetable.view');
        Sis::assertEnabled();

        $versions = TimetableVersion::with('campus:id,name')->orderByDesc('id')->get();
        $version = $request->query('version') ? TimetableVersion::find($request->query('version')) : ($versions->firstWhere('status', 'published') ?? $versions->first());
        $view = in_array($request->query('view'), self::VIEWS, true) ? $request->query('view') : 'class';
        $user = auth('web')->user();

        $payload = [
            'versions' => $versions->map(fn (TimetableVersion $v) => $this->versionRow($v))->values(),
            'version' => $version ? $this->versionRow($version) : null,
            'view' => $view,
            'subject' => $request->query('subject') ? (int) $request->query('subject') : null,
            'can' => [
                'view' => true,
                'edit' => (bool) $user?->can('sis_timetable.edit'),
                'approve' => (bool) $user?->can('sis_timetable.edit'),
                'publish' => (bool) $user?->can('sis_timetable.publish'),
                'import' => (bool) $user?->can('sis_timetable.edit'),
            ],
            'years' => AcademicYear::orderByDesc('starts_on')->get(['id', 'name'])->values(),
            'campuses' => Campus::orderBy('name')->get(['id', 'name'])->values(),
            'lookups' => $this->lookups($version),
        ];

        if ($version) {
            $payload += $this->gridPayload($version, $view, $payload['subject']);
        }

        return Inertia::render('Sis/Timetable/Index', $payload);
    }

    public function tools(Request $request)
    {
        $this->must('sis_timetable.view');
        Sis::assertEnabled();
        $tab = in_array($request->query('tab'), ['workload', 'compare', 'cover'], true) ? $request->query('tab') : 'workload';
        $versions = TimetableVersion::with('campus:id,name')->orderByDesc('id')->get();
        $a = $request->query('a') ? TimetableVersion::find($request->query('a')) : $versions->first();
        $b = $request->query('b') ? TimetableVersion::find($request->query('b')) : null;
        $date = Carbon::parse($request->query('date', Carbon::today()->toDateString()));

        $payload = [
            'tab' => $tab,
            'versions' => $versions->map(fn ($v) => $this->versionRow($v))->values(),
            'canEdit' => (bool) auth('web')->user()?->can('sis_timetable.edit'),
            'date' => $date->toDateString(),
        ];

        if ($tab === 'workload' && $a) {
            $payload['workload'] = Timetable::workload($a);
            $payload['versionId'] = $a->id;
        }
        if ($tab === 'compare' && $a && $b) {
            $payload['diff'] = Timetable::compare($a, $b);
            $payload['versionId'] = $a->id;
            $payload['otherId'] = $b->id;
        }
        if ($tab === 'cover' && $a) {
            $payload['versionId'] = $a->id;
            $payload['slots'] = $a->slots()->with(['period', 'classGroup', 'teacher:id,name'])->whereNotNull('user_id')
                ->orderBy('day')->orderBy('period_id')->get()->map(fn (TimetableSlot $s) => [
                    'id' => $s->id, 'day' => $s->day, 'period' => $s->period?->name, 'class_group' => $s->classGroup?->name, 'teacher' => $s->teacher?->name,
                ])->values();
            $slotId = $request->query('slot');
            $slot = $slotId ? $a->slots()->find($slotId) : null;
            $payload['slotId'] = $slot?->id;
            $payload['free'] = $slot && $slot->period_id
                ? Timetable::freeTeachers($a, $slot->day, $slot->period_id, $date)->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values()
                : [];
            $payload['coverRows'] = \App\Models\Sis\CoverAssignment::with(['slot.classGroup', 'absentUser:id,name', 'coverUser:id,name'])
                ->whereDate('date', $date->toDateString())->get()->map(fn ($c) => [
                    'id' => $c->id, 'class_group' => $c->slot?->classGroup?->name, 'absent' => $c->absentUser?->name,
                    'cover' => $c->coverUser?->name, 'reason' => $c->reason,
                ])->values();
        }

        return Inertia::render('Sis/Timetable/Tools', $payload);
    }

    public function storeVersion(Request $request)
    {
        $this->must('sis_timetable.edit');
        $data = $request->validate([
            'academic_year_id' => ['required', 'integer', Rule::exists('sis_academic_years', 'id')->where('school_id', Tenant::id())],
            'campus_id' => ['required', 'integer', Rule::exists('campuses', 'id')->where('school_id', Tenant::id())],
            'name' => ['required', 'string', 'max:80'],
            'cycle_days' => ['required', 'integer', 'between:5,10'],
            'cycle_starts_on' => ['nullable', 'date'],
        ]);

        return $this->attempt(fn () => Timetable::createVersion($data, auth('web')->user()), fn ($v) => redirect()->to($this->indexUrl($request, ['version' => $v->id])));
    }

    public function copyVersion(Request $request)
    {
        $this->must('sis_timetable.edit');
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $source = TimetableVersion::findOrFail($request->route('version'));

        return $this->attempt(fn () => Timetable::copyVersion($source, $data['name'], auth('web')->user()), fn ($v) => redirect()->to($this->indexUrl($request, ['version' => $v->id])));
    }

    public function approve(Request $request)
    {
        $this->must('sis_timetable.edit');
        $version = TimetableVersion::findOrFail($request->route('version'));

        return $this->attempt(fn () => Timetable::approve($version, auth('web')->user()), fn () => $this->ok(__('sis_timetable.approved')));
    }

    public function publish(Request $request)
    {
        $this->must('sis_timetable.publish');
        $data = $request->validate(['effective_from' => ['required', 'date']]);
        $version = TimetableVersion::findOrFail($request->route('version'));

        return $this->attempt(fn () => Timetable::publish($version, Carbon::parse($data['effective_from']), auth('web')->user()), fn () => $this->ok(__('sis_timetable.published')));
    }

    public function archive(Request $request)
    {
        $this->must('sis_timetable.publish');
        $version = TimetableVersion::findOrFail($request->route('version'));

        return $this->attempt(fn () => Timetable::archive($version, auth('web')->user()), fn () => $this->ok(__('sis_timetable.archived')));
    }

    public function storeCell(Request $request)
    {
        $this->must('sis_timetable.edit');
        $version = TimetableVersion::findOrFail($request->route('version'));
        $data = $this->cellData($request, $version);

        return $this->attempt(fn () => Timetable::saveSlot($version, $data, null, auth('web')->user()), fn () => $this->ok(__('sis_timetable.cell_saved')));
    }

    public function updateCell(Request $request)
    {
        $this->must('sis_timetable.edit');
        $slot = TimetableSlot::with('version')->findOrFail($request->route('slot'));
        $data = $this->cellData($request, $slot->version);

        return $this->attempt(fn () => Timetable::saveSlot($slot->version, $data, $slot, auth('web')->user()), fn () => $this->ok(__('sis_timetable.cell_saved')));
    }

    public function destroyCell(Request $request)
    {
        $this->must('sis_timetable.edit');
        $slot = TimetableSlot::with('version')->findOrFail($request->route('slot'));

        return $this->attempt(fn () => Timetable::deleteSlot($slot, auth('web')->user()), fn () => $this->ok(__('sis_timetable.cell_removed')));
    }

    /** Step 1 of the CSV import: read the file, show each row with its error or clash. Nothing is saved yet. */
    public function importPreview(Request $request)
    {
        $this->must('sis_timetable.edit');
        $request->validate([
            'version_id' => ['required', 'integer'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);
        $version = TimetableVersion::findOrFail($request->input('version_id'));
        if (in_array($version->status, ['published', 'archived'], true)) {
            return back()->withErrors(['timetable' => __('sis_timetable.errors.read_only')]);
        }

        $result = Timetable::parseCsv((string) file_get_contents($request->file('file')->getRealPath()), $version);
        $valid = array_values(array_filter($result['rows'], fn ($r) => $r['error'] === null));

        return Inertia::render('Sis/Timetable/Import', [
            'version' => $this->versionRow($version),
            'rows' => $result['rows'],
            'clashes' => $result['clashes'],
            'validCount' => count($valid),
            'errorCount' => count($result['rows']) - count($valid),
            'commitRows' => array_map(fn ($r) => [
                'day' => $r['day'], 'period_id' => $r['period_id'], 'class_group_id' => $r['class_group_id'],
                'room_id' => $r['room_id'], 'user_id' => $r['user_id'],
            ], $valid),
        ]);
    }

    /** Step 2: save the rows the preview accepted, as draft slots. */
    public function importStore(Request $request)
    {
        $this->must('sis_timetable.edit');
        $data = $request->validate([
            'version_id' => ['required', 'integer'],
            'rows' => ['required', 'array', 'min:1', 'max:2000'],
            'rows.*.day' => ['required', 'integer'],
            'rows.*.period_id' => ['required', 'integer'],
            'rows.*.class_group_id' => ['required', 'integer'],
            'rows.*.room_id' => ['nullable', 'integer'],
            'rows.*.user_id' => ['nullable', 'integer'],
        ]);
        $version = TimetableVersion::findOrFail($data['version_id']);

        try {
            $count = Timetable::importRows($version, $data['rows'], auth('web')->user());
        } catch (SisRuleException $e) {
            return back()->withInput()->withErrors(['timetable' => $e->getMessage()]);
        }

        return redirect()->to($this->indexUrl($request, ['version' => $version->id]))->with('success', __('sis_timetable.imported', ['count' => $count]));
    }

    public function cover(Request $request)
    {
        $this->must('sis_timetable.edit');
        $data = $request->validate([
            'slot_id' => ['required', 'integer'],
            'date' => ['required', 'date'],
            'cover_user_id' => ['required', 'integer', Rule::in(Structure::staffOptions()->pluck('id')->all())],
            'reason' => ['nullable', 'string', 'max:120'],
        ]);
        $slot = TimetableSlot::with('version')->findOrFail($data['slot_id']);

        return $this->attempt(fn () => Timetable::cover($slot, Carbon::parse($data['date']), (int) $data['cover_user_id'], $data['reason'] ?? null, auth('web')->user()),
            fn () => $this->ok(__('sis_timetable.covered')));
    }

    /** Runs a write and turns a rule error into a message on the form. */
    private function attempt(callable $fn, callable $then)
    {
        try {
            $result = $fn();
        } catch (SisRuleException $e) {
            return back()->withInput()->withErrors(['timetable' => $e->getMessage()]);
        }

        return $then($result);
    }

    /** The timetable page URL under the same school prefix the request came in on (/sis or /s/{school}/sis). */
    private function indexUrl(Request $request, array $query = []): string
    {
        $prefix = Str::before('/'.ltrim($request->path(), '/'), '/sis/');

        return $prefix.'/sis/timetable'.($query ? '?'.http_build_query($query) : '');
    }

    private function cellData(Request $request, TimetableVersion $version): array
    {
        return $request->validate([
            'day' => ['required', 'integer', 'between:1,'.$version->cycle_days],
            'period_id' => ['required', 'integer', Rule::exists('sis_periods', 'id')->where('school_id', Tenant::id())],
            'class_group_id' => ['required', 'integer', Rule::exists('sis_class_groups', 'id')->where('school_id', Tenant::id())],
            'room_id' => ['nullable', 'integer', Rule::exists('sis_rooms', 'id')->where('school_id', Tenant::id())],
            'extra_room_ids' => ['nullable', 'array', 'max:5'],
            'extra_room_ids.*' => ['integer', Rule::exists('sis_rooms', 'id')->where('school_id', Tenant::id())],
            'user_id' => ['nullable', 'integer', Rule::in(Structure::staffOptions()->pluck('id')->all())],
            'is_double' => ['boolean'],
        ]);
    }

    private function versionRow(TimetableVersion $v): array
    {
        return [
            'id' => $v->id, 'name' => $v->name, 'status' => $v->status, 'cycle_days' => $v->cycle_days,
            'campus' => $v->campus?->name, 'campus_id' => $v->campus_id, 'academic_year_id' => $v->academic_year_id,
            'cycle_starts_on' => $v->cycle_starts_on?->toDateString(),
            'effective_from' => $v->effective_from?->toDateString(), 'effective_to' => $v->effective_to?->toDateString(),
            'approved_at' => $v->approved_at?->toDateString(), 'published_at' => $v->published_at?->toDateString(),
        ];
    }

    private function lookups(?TimetableVersion $version): array
    {
        $groups = ClassGroup::with('course.subject:id,name_en,name_ar')
            ->when($version, fn ($q) => $q->where('campus_id', $version->campus_id)->where('academic_year_id', $version->academic_year_id))
            ->orderBy('name')->get()->map(fn (ClassGroup $g) => ['id' => $g->id, 'label' => $g->name, 'subject' => $g->course?->subject?->displayName()])->values();

        return [
            'classGroups' => $groups,
            'teachers' => Structure::staffOptions()->map(fn ($u) => ['id' => $u->id, 'label' => $u->name])->values(),
            'rooms' => Room::when($version, fn ($q) => $q->where('campus_id', $version->campus_id))->orderBy('name')->get(['id', 'name', 'capacity'])
                ->map(fn (Room $r) => ['id' => $r->id, 'label' => $r->name, 'capacity' => $r->capacity])->values(),
        ];
    }

    /** The grid for one version: periods (rows), cycle days (columns), cells for the selected class, teacher or room. */
    private function gridPayload(TimetableVersion $version, string $view, ?int $subject): array
    {
        $at = $version->effective_from ?? Carbon::today();
        $schedule = SchoolCalendar::scheduleFor($at, $version->campus_id);
        $periods = $schedule ? $schedule->periods()->orderBy('sort')->get() : collect();

        $slots = $version->slots()->with(['period', 'classGroup.course.subject:id,name_en,name_ar', 'room:id,name', 'teacher:id,name'])->get();
        $clashes = Timetable::clashes($version);
        $clashSlotIds = collect($clashes)->pluck('slot_ids')->flatten()->unique()->all();

        $picked = $subject ? $slots->filter(fn (TimetableSlot $s) => match ($view) {
            'class' => (int) $s->class_group_id === $subject,
            'teacher' => (int) $s->user_id === $subject,
            default => (int) $s->room_id === $subject || in_array($subject, array_map('intval', $s->extra_room_ids ?? []), true),
        }) : collect();

        return [
            'periods' => $periods->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'start' => substr((string) $p->starts_at, 0, 5), 'end' => substr((string) $p->ends_at, 0, 5), 'isBreak' => (bool) $p->is_break])->values(),
            'days' => range(1, $version->cycle_days),
            'cells' => $picked->map(fn (TimetableSlot $s) => [
                'id' => $s->id, 'day' => (int) $s->day, 'periodId' => $s->period_id, 'classGroupId' => $s->class_group_id,
                'classGroup' => $s->classGroup?->name, 'subject' => $s->classGroup?->course?->subject?->displayName(),
                'roomId' => $s->room_id, 'room' => $s->room?->name, 'userId' => $s->user_id, 'teacher' => $s->teacher?->name,
                'isDouble' => (bool) $s->is_double, 'clash' => in_array($s->id, $clashSlotIds, true),
            ])->values(),
            'clashes' => $clashes,
            'editable' => ! in_array($version->status, ['published', 'archived'], true),
        ];
    }
}
