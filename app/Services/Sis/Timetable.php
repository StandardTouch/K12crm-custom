<?php

namespace App\Services\Sis;

use App\Models\Sis\ClassGroup;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\CoverAssignment;
use App\Models\Sis\Period;
use App\Models\Sis\Room;
use App\Models\Sis\TimetableSlot;
use App\Models\Sis\TimetableVersion;
use App\Models\Student;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SIS-09 and SIS-22: timetable versions, slots, clash checks, approval and publishing, CSV import, cover, and
 * the read calls that other lanes and portals use: forStudent, forTeacher, periodsForTeacher.
 *
 * A version runs for one campus and year. Its slots use a cycle day (1..cycle_days). A weekly timetable (5 days)
 * maps cycle day to the position of the weekday in the working week. A rotating cycle (6 to 10 days) counts school
 * days from the cycle start, so holidays are skipped. Only one version per campus is published for any date.
 */
class Timetable
{
    public const MIN_CYCLE = 5;

    public const MAX_CYCLE = 10;

    public const DEFAULT_MAX_PERIODS = 25;

    // ---------------------------------------------------------------------
    // Versions
    // ---------------------------------------------------------------------

    public static function createVersion(array $data, ?User $by = null): TimetableVersion
    {
        Sis::assertEnabled();
        $cycle = (int) ($data['cycle_days'] ?? self::MIN_CYCLE);
        if ($cycle < self::MIN_CYCLE || $cycle > self::MAX_CYCLE) {
            throw new SisRuleException(__('sis_timetable.errors.cycle_range'));
        }

        return DB::transaction(function () use ($data, $cycle, $by) {
            $version = TimetableVersion::create([
                'school_id' => Tenant::id(),
                'academic_year_id' => (int) $data['academic_year_id'],
                'campus_id' => (int) $data['campus_id'],
                'name' => trim($data['name']),
                'status' => 'draft',
                'cycle_days' => $cycle,
                'cycle_starts_on' => $cycle > self::MIN_CYCLE && ! empty($data['cycle_starts_on']) ? Carbon::parse($data['cycle_starts_on']) : null,
            ]);
            SisAudit::record('timetable.version.create', $version, null, ['name' => $version->name, 'cycle_days' => $cycle], 'ui', $by);

            return $version;
        });
    }

    /** A new draft with the same slots as a version (for example, a new version from the published one). */
    public static function copyVersion(TimetableVersion $source, string $name, ?User $by = null): TimetableVersion
    {
        Sis::assertEnabled();

        return DB::transaction(function () use ($source, $name, $by) {
            $copy = TimetableVersion::create([
                'school_id' => $source->school_id, 'academic_year_id' => $source->academic_year_id, 'campus_id' => $source->campus_id,
                'name' => $name, 'status' => 'draft', 'cycle_days' => $source->cycle_days, 'cycle_starts_on' => $source->cycle_starts_on,
            ]);
            foreach ($source->slots()->get() as $slot) {
                TimetableSlot::create([
                    'school_id' => $source->school_id, 'version_id' => $copy->id, 'day' => $slot->day, 'period_id' => $slot->period_id,
                    'class_group_id' => $slot->class_group_id, 'room_id' => $slot->room_id, 'extra_room_ids' => $slot->extra_room_ids,
                    'user_id' => $slot->user_id, 'is_double' => $slot->is_double,
                ]);
            }
            SisAudit::record('timetable.version.copy', $copy, null, ['from' => $source->id], 'ui', $by);

            return $copy;
        });
    }

    /** Approves a draft. Clashes block approval, not saving a draft. */
    public static function approve(TimetableVersion $version, ?User $by = null): TimetableVersion
    {
        Sis::assertEnabled();
        if ($version->status !== 'draft') {
            throw new SisRuleException(__('sis_timetable.errors.not_draft'));
        }
        if (self::clashes($version)) {
            throw new SisRuleException(__('sis_timetable.errors.clashes_block_approval'));
        }

        $before = ['status' => $version->status];
        $version->update(['status' => 'approved', 'approved_by' => $by?->id, 'approved_at' => now()]);
        SisAudit::record('timetable.version.approve', $version, $before, ['status' => 'approved'], 'ui', $by);

        return $version->fresh();
    }

    /**
     * Publishes an approved version from a date. Any other published version for the campus that starts before
     * that date ends the day before. One that starts on or after it is a conflict.
     */
    public static function publish(TimetableVersion $version, Carbon $effectiveFrom, ?User $by = null): TimetableVersion
    {
        Sis::assertEnabled();
        if ($version->status !== 'approved') {
            throw new SisRuleException(__('sis_timetable.errors.not_approved'));
        }

        return DB::transaction(function () use ($version, $effectiveFrom, $by) {
            $from = $effectiveFrom->copy()->startOfDay();
            $others = TimetableVersion::where('campus_id', $version->campus_id)->where('status', 'published')
                ->where('id', '!=', $version->id)->lockForUpdate()->get();

            foreach ($others as $other) {
                if ($other->effective_from && $other->effective_from->gte($from)) {
                    throw new SisRuleException(__('sis_timetable.errors.overlap', ['name' => $other->name]));
                }
                if (! $other->effective_to || $other->effective_to->gte($from)) {
                    $other->update(['effective_to' => $from->copy()->subDay()->toDateString()]);
                }
            }

            $before = ['status' => $version->status, 'effective_from' => $version->effective_from?->toDateString()];
            $version->update([
                'status' => 'published', 'effective_from' => $from->toDateString(), 'effective_to' => null, 'published_at' => now(),
            ]);
            SisAudit::record('timetable.version.publish', $version, $before, ['status' => 'published', 'effective_from' => $from->toDateString()], 'ui', $by);

            return $version->fresh();
        });
    }

    public static function archive(TimetableVersion $version, ?User $by = null): TimetableVersion
    {
        Sis::assertEnabled();
        if ($version->status === 'published') {
            throw new SisRuleException(__('sis_timetable.errors.archive_published'));
        }
        $version->update(['status' => 'archived']);
        SisAudit::record('timetable.version.archive', $version, null, ['status' => 'archived'], 'ui', $by);

        return $version->fresh();
    }

    // ---------------------------------------------------------------------
    // Slots and clashes
    // ---------------------------------------------------------------------

    /**
     * Adds or changes one lesson in a draft. Editing an approved version sends it back to draft, since the
     * approved copy would no longer be what was checked. Published versions are read only.
     */
    public static function saveSlot(TimetableVersion $version, array $data, ?TimetableSlot $slot = null, ?User $by = null): TimetableSlot
    {
        Sis::assertEnabled();
        if (in_array($version->status, ['published', 'archived'], true)) {
            throw new SisRuleException(__('sis_timetable.errors.read_only'));
        }
        $attrs = self::slotAttributes($version, $data);

        return DB::transaction(function () use ($version, $attrs, $slot, $by) {
            $before = $slot?->only(array_keys($attrs));
            if ($slot) {
                $slot->update($attrs);
            } else {
                $slot = TimetableSlot::create(['version_id' => $version->id] + $attrs);
            }
            if ($version->status === 'approved') {
                $version->update(['status' => 'draft', 'approved_by' => null, 'approved_at' => null]);
            }
            SisAudit::record($before === null ? 'timetable.slot.create' : 'timetable.slot.update', $version, $before, $slot->only(array_keys($attrs)), 'ui', $by);

            return $slot->fresh();
        });
    }

    public static function deleteSlot(TimetableSlot $slot, ?User $by = null): void
    {
        Sis::assertEnabled();
        $version = $slot->version;
        if (in_array($version->status, ['published', 'archived'], true)) {
            throw new SisRuleException(__('sis_timetable.errors.read_only'));
        }
        $before = $slot->only(['day', 'period_id', 'class_group_id', 'room_id', 'user_id']);
        $slot->delete();
        if ($version->status === 'approved') {
            $version->update(['status' => 'draft', 'approved_by' => null, 'approved_at' => null]);
        }
        SisAudit::record('timetable.slot.delete', $version, $before, null, 'ui', $by);
    }

    /** Clash list for a saved version. Uses the version's effective date (or today) for student groups. */
    public static function clashes(TimetableVersion $version): array
    {
        $slots = $version->slots()->with('room')->get()->map(fn (TimetableSlot $s) => self::slotRow($s))->all();

        return self::checkClashes($slots, self::asOf($version));
    }

    /** Elective conflict report: pairs of class groups in the same period that share a student. */
    public static function studentConflicts(TimetableVersion $version): array
    {
        return array_values(array_filter(self::clashes($version), fn (array $c) => $c['type'] === 'student'));
    }

    /**
     * Clash check for plain slot rows: [id?, day, period_id, class_group_id, room_ids[], user_id?].
     * Used by saved versions and by the CSV preview (which has no ids yet).
     *
     * @param  list<array{id: ?int, day: int, period_id: int, class_group_id: int, room_ids: list<int>, user_id: ?int, room_id: ?int}>  $slots
     * @return list<array{type: string, day: int, period_id: int, slot_ids: list<int>, count: int, message: string}>
     */
    public static function checkClashes(array $slots, Carbon $onDate): array
    {
        $clashes = [];
        $groupIds = collect($slots)->pluck('class_group_id')->unique()->values()->all();
        $members = ClassGroupMember::whereIn('class_group_id', $groupIds)->onDate($onDate->toDateString())
            ->get(['class_group_id', 'student_id'])->groupBy('class_group_id')
            ->map(fn (EloquentCollection $rows) => $rows->pluck('student_id')->map(fn ($id) => (int) $id)->unique()->values()->all());

        $caps = Room::whereIn('id', collect($slots)->pluck('room_id')->filter()->unique()->all())->pluck('capacity', 'id');
        foreach ($slots as $s) {
            $size = count($members[$s['class_group_id']] ?? []);
            $cap = $s['room_id'] ? ($caps[$s['room_id']] ?? null) : null;
            if ($cap && $size > $cap) {
                $clashes[] = self::clash('capacity', $s['day'], $s['period_id'], array_filter([$s['id']]), $size, ['capacity' => $cap]);
            }
        }

        foreach (collect($slots)->groupBy(fn (array $s) => $s['day'].':'.$s['period_id']) as $items) {
            $items = $items->values()->all();
            $n = count($items);
            for ($i = 0; $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $a = $items[$i];
                    $b = $items[$j];
                    $ids = array_values(array_filter([$a['id'], $b['id']]));
                    $day = $a['day'];
                    $period = $a['period_id'];

                    if ($a['user_id'] && $a['user_id'] === $b['user_id']) {
                        $clashes[] = self::clash('teacher', $day, $period, $ids);
                    }
                    if (array_intersect($a['room_ids'], $b['room_ids'])) {
                        $clashes[] = self::clash('room', $day, $period, $ids);
                    }
                    if ($a['class_group_id'] === $b['class_group_id']) {
                        $clashes[] = self::clash('class', $day, $period, $ids);
                        continue;
                    }
                    $shared = count(array_intersect($members[$a['class_group_id']] ?? [], $members[$b['class_group_id']] ?? []));
                    if ($shared > 0) {
                        $clashes[] = self::clash('student', $day, $period, $ids, $shared);
                    }
                }
            }
        }

        return $clashes;
    }

    // ---------------------------------------------------------------------
    // Read calls for other lanes and portals
    // ---------------------------------------------------------------------

    /** Lessons a student has on a date, from published versions. Empty on a closed day. */
    public static function forStudent(Student $student, $date): array
    {
        Sis::assertEnabled();
        $day = Carbon::parse($date)->startOfDay();
        $groupIds = ClassGroupMember::where('student_id', $student->id)->onDate($day->toDateString())->pluck('class_group_id');
        if ($groupIds->isEmpty()) {
            return [];
        }

        $slots = TimetableSlot::with(['version', 'period', 'classGroup.course.subject:id,name_en,name_ar', 'room:id,name', 'teacher:id,name'])
            ->whereIn('class_group_id', $groupIds)
            ->whereHas('version', fn ($q) => $q->coveringDate($day->toDateString()))
            ->get();

        return self::entries($slots, $day);
    }

    /** Lessons a teacher has on a date: own slots, minus slots covered by someone else, plus cover taken. */
    public static function forTeacher(User $user, $date): array
    {
        Sis::assertEnabled();
        $day = Carbon::parse($date)->startOfDay();
        $iso = $day->toDateString();

        $own = TimetableSlot::with(['version', 'period', 'classGroup.course.subject:id,name_en,name_ar', 'room:id,name', 'teacher:id,name'])
            ->where('user_id', $user->id)
            ->whereHas('version', fn ($q) => $q->coveringDate($iso))
            ->get();
        $absentFor = CoverAssignment::where('absent_user_id', $user->id)->whereDate('date', $iso)->pluck('slot_id')->all();
        $rows = self::entries($own->reject(fn (TimetableSlot $s) => in_array($s->id, $absentFor, true))->values(), $day);

        $covering = CoverAssignment::with(['slot.version', 'slot.period', 'slot.classGroup.course.subject:id,name_en,name_ar', 'slot.room:id,name', 'slot.teacher:id,name'])
            ->where('cover_user_id', $user->id)->whereDate('date', $iso)->get();
        foreach (self::entries($covering->pluck('slot')->filter()->values(), $day) as $entry) {
            $entry['cover'] = true;
            $rows[] = $entry;
        }

        usort($rows, fn (array $a, array $b) => strcmp($a['starts_at'], $b['starts_at']));

        return $rows;
    }

    /**
     * The read call for per-period attendance and My day: [{class_group_id, period_id, starts_at, ends_at, room}].
     */
    public static function periodsForTeacher(User $user, $date): array
    {
        return array_map(fn (array $e) => [
            'class_group_id' => $e['class_group_id'],
            'period_id' => $e['period_id'],
            'starts_at' => $e['starts_at'],
            'ends_at' => $e['ends_at'],
            'room' => $e['room'],
            'class_group' => $e['class_group'],
            'subject' => $e['subject'],
            'cover' => $e['cover'],
        ], self::forTeacher($user, $date));
    }

    /** Every timetabled lesson on a date, for all teachers. */
    public static function lessonsOn(Carbon $date): array
    {
        Sis::assertEnabled();
        $day = $date->copy()->startOfDay();

        return self::entries(TimetableSlot::with(['version', 'period', 'classGroup.course.subject:id,name_en,name_ar', 'room:id,name', 'teacher:id,name'])
            ->whereHas('version', fn ($q) => $q->coveringDate($day->toDateString()))->get(), $day);
    }

    /**
     * Cycle day (1..cycle_days) that a version uses on a date, or null on a closed day or before the cycle starts.
     */
    public static function cycleDay(Carbon $date, TimetableVersion $version): ?int
    {
        if (! SchoolCalendar::isSchoolDay($date, $version->campus_id)) {
            return null;
        }
        $cycle = max(1, (int) $version->cycle_days);

        if ($cycle <= self::MIN_CYCLE) {
            $working = array_values(CountryRules::workingDaysFor(Tenant::school()));
            $position = array_search($date->dayOfWeekIso, $working, true);

            return $position === false ? null : (($position % $cycle) + 1);
        }

        $start = ($version->cycle_starts_on ?? $version->effective_from ?? $date)->copy()->startOfDay();
        $days = SchoolCalendar::schoolDays($start, $date, $version->campus_id);
        if (! $days) {
            return null;
        }

        return ((count($days) - 1) % $cycle) + 1;
    }

    // ---------------------------------------------------------------------
    // Cover and the free-teacher finder
    // ---------------------------------------------------------------------

    /** Covers a slot for one date. The absent teacher is the slot's own teacher; the cover must be a different user. */
    public static function cover(TimetableSlot $slot, Carbon $date, ?int $coverUserId, ?string $reason, ?User $by = null): CoverAssignment
    {
        Sis::assertEnabled();
        if (! $slot->user_id) {
            throw new SisRuleException(__('sis_timetable.errors.slot_has_no_teacher'));
        }
        $version = $slot->version;
        if (self::cycleDay($date, $version) !== (int) $slot->day) {
            throw new SisRuleException(__('sis_timetable.errors.slot_not_on_date'));
        }
        if ($coverUserId === (int) $slot->user_id) {
            throw new SisRuleException(__('sis_timetable.errors.cover_same_teacher'));
        }

        $iso = $date->toDateString();
        if ($coverUserId !== null) {
            $teaches = $version->slots()->where('day', $slot->day)->where('period_id', $slot->period_id)->where('user_id', $coverUserId)->exists();
            $covers = CoverAssignment::whereDate('date', $iso)->where('cover_user_id', $coverUserId)->where('slot_id', '!=', $slot->id)
                ->whereHas('slot', fn ($q) => $q->where('day', $slot->day)->where('period_id', $slot->period_id))->exists();
            if ($teaches || $covers) {
                throw new SisRuleException(__('sis_timetable.errors.cover_teacher_busy'));
            }
        }

        $existing = CoverAssignment::where('slot_id', $slot->id)->whereDate('date', $iso)->first();
        $before = $existing?->cover_user_id;
        $values = ['school_id' => $slot->school_id, 'absent_user_id' => $slot->user_id, 'cover_user_id' => $coverUserId, 'reason' => $reason];
        if ($existing) {
            $existing->update($values);
            $row = $existing;
        } else {
            $row = CoverAssignment::create(['slot_id' => $slot->id, 'date' => $iso] + $values);
        }
        SisAudit::record('timetable.cover', $slot, ['cover_user_id' => $before], ['date' => $iso, 'cover_user_id' => $coverUserId], 'ui', $by);
        if ($coverUserId && (int) $before !== $coverUserId) {
            User::find($coverUserId)?->notify(new \App\Notifications\Sis\CoverAssigned($row->load('slot.period', 'slot.classGroup')));
        }

        return $row;
    }

    /** Staff who have no lesson, cover or absence in that cycle day and period. */
    public static function freeTeachers(TimetableVersion $version, int $day, int $periodId, Carbon $date): Collection
    {
        Sis::assertEnabled();
        $busy = $version->slots()->where('day', $day)->where('period_id', $periodId)->whereNotNull('user_id')->pluck('user_id')->all();
        $iso = $date->toDateString();
        $covers = CoverAssignment::whereDate('date', $iso)->whereHas('slot', fn ($q) => $q->where('day', $day)->where('period_id', $periodId))
            ->get(['absent_user_id', 'cover_user_id']);
        $busy = array_merge($busy, $covers->pluck('absent_user_id')->all(), $covers->pluck('cover_user_id')->filter()->all());

        return Structure::staffOptions()->reject(fn (User $u) => in_array($u->id, array_map('intval', $busy), true))->values();
    }

    // ---------------------------------------------------------------------
    // Workload and comparison
    // ---------------------------------------------------------------------

    /** Periods per week for each teacher in a version, against the school's limit. */
    public static function workload(TimetableVersion $version): array
    {
        $limit = (int) (Tenant::school()?->setting('sis.timetable.max_periods_per_week', self::DEFAULT_MAX_PERIODS) ?? self::DEFAULT_MAX_PERIODS);
        $counts = $version->slots()->reorder()->whereNotNull('user_id')->selectRaw('user_id, count(*) as periods')->groupBy('user_id')->pluck('periods', 'user_id');
        $names = User::whereIn('id', $counts->keys()->all())->pluck('name', 'id');

        return $counts->map(fn ($periods, $userId) => [
            'user_id' => (int) $userId, 'name' => $names[$userId] ?? '', 'periods' => (int) $periods, 'limit' => $limit, 'over' => (int) $periods > $limit,
        ])->sortByDesc('periods')->values()->all();
    }

    /** Lines that differ between two versions. Keys: day, period, class group, room, teacher. */
    public static function compare(TimetableVersion $a, TimetableVersion $b): array
    {
        $rowsA = self::labelled($a);
        $rowsB = self::labelled($b);
        $keysA = array_column($rowsA, 'key');
        $keysB = array_column($rowsB, 'key');

        return [
            'only_a' => array_values(array_filter($rowsA, fn ($r) => ! in_array($r['key'], $keysB, true))),
            'only_b' => array_values(array_filter($rowsB, fn ($r) => ! in_array($r['key'], $keysA, true))),
            'same' => count(array_intersect($keysA, $keysB)),
        ];
    }

    // ---------------------------------------------------------------------
    // CSV import
    // ---------------------------------------------------------------------

    /**
     * Reads a CSV with the columns day, period, class_group, room, teacher_email (header row, any order; or no
     * header, in that order). Matches names and codes to this campus and year. Returns one row per line with an
     * error text when it cannot be used, plus the clash check of the rows that can.
     *
     * @return array{rows: list<array<string, mixed>>, clashes: list<array<string, mixed>>}
     */
    public static function parseCsv(string $contents, TimetableVersion $version): array
    {
        Sis::assertEnabled();
        $lines = array_values(array_filter(preg_split('/\r\n|\n|\r/', trim($contents)), fn ($l) => trim($l) !== ''));
        $table = array_map('str_getcsv', $lines);
        $header = ['day', 'period', 'class_group', 'room', 'teacher_email'];
        if ($table && in_array('day', array_map(fn ($c) => strtolower(trim($c)), $table[0]), true)) {
            $index = array_map(fn ($c) => strtolower(trim($c)), array_shift($table));
        } else {
            $index = $header;
        }

        $periods = self::periodsByKey($version);
        $groups = ClassGroup::where('academic_year_id', $version->academic_year_id)->where('campus_id', $version->campus_id)->get(['id', 'name', 'code']);
        $rooms = Room::where('campus_id', $version->campus_id)->get(['id', 'name']);
        $teachers = User::whereIn('id', Structure::staffOptions()->pluck('id')->all())->get(['id', 'email', 'name'])
            ->keyBy(fn (User $u) => strtolower((string) $u->email));

        $rows = [];
        foreach ($table as $i => $cells) {
            $get = function (string $name) use ($index, $cells) {
                $pos = array_search($name, $index, true);

                return $pos === false ? '' : trim((string) ($cells[$pos] ?? ''));
            };
            $row = ['line' => $i + 2, 'day' => (int) $get('day'), 'period_id' => null, 'period' => $get('period'), 'class_group_id' => null,
                'class_group' => $get('class_group'), 'room_id' => null, 'room' => $get('room'), 'user_id' => null, 'teacher' => $get('teacher_email'), 'error' => null];

            if ($row['day'] < 1 || $row['day'] > $version->cycle_days) {
                $row['error'] = __('sis_timetable.import.bad_day', ['max' => $version->cycle_days]);
            } elseif (! ($period = $periods[strtolower($row['period'])] ?? null)) {
                $row['error'] = __('sis_timetable.import.unknown_period');
            } elseif (! ($group = $groups->first(fn ($g) => strcasecmp((string) $g->code, $row['class_group']) === 0 || strcasecmp($g->name, $row['class_group']) === 0))) {
                $row['error'] = __('sis_timetable.import.unknown_group');
            } elseif ($row['room'] !== '' && ! ($room = $rooms->first(fn ($r) => strcasecmp($r->name, $row['room']) === 0))) {
                $row['error'] = __('sis_timetable.import.unknown_room');
            } elseif ($row['teacher'] !== '' && ! ($teacher = $teachers[strtolower($row['teacher'])] ?? null)) {
                $row['error'] = __('sis_timetable.import.unknown_teacher');
            } else {
                $row['period_id'] = $period->id;
                $row['class_group_id'] = $group->id;
                $row['room_id'] = $room->id ?? null;
                $row['user_id'] = $teacher->id ?? null;
                $row['teacher'] = $teacher?->name ?? '';
                $row['room'] = $room->name ?? '';
                $row['class_group'] = $group->name;
            }
            $rows[] = $row;
        }

        $usable = array_values(array_filter($rows, fn ($r) => $r['error'] === null));
        $existing = $version->slots()->with('room')->get()->map(fn (TimetableSlot $s) => self::slotRow($s))->all();
        $proposed = array_map(fn (array $r) => ['id' => null, 'day' => $r['day'], 'period_id' => $r['period_id'], 'class_group_id' => $r['class_group_id'],
            'room_id' => $r['room_id'], 'room_ids' => $r['room_id'] ? [$r['room_id']] : [], 'user_id' => $r['user_id']], $usable);

        return ['rows' => $rows, 'clashes' => self::checkClashes(array_merge($existing, $proposed), self::asOf($version))];
    }

    /**
     * Writes the rows from a checked CSV as draft slots. Each row is checked again, so a tampered form cannot add
     * rows from another school. Rooms are checked against the version's campus too. Returns how many slots were created.
     */
    public static function importRows(TimetableVersion $version, array $rows, ?User $by = null): int
    {
        Sis::assertEnabled();
        $created = 0;
        DB::transaction(function () use ($version, $rows, $by, &$created) {
            foreach ($rows as $row) {
                $data = [
                    'day' => (int) ($row['day'] ?? 0), 'period_id' => (int) ($row['period_id'] ?? 0),
                    'class_group_id' => (int) ($row['class_group_id'] ?? 0), 'room_id' => $row['room_id'] ?? null,
                    'user_id' => $row['user_id'] ?? null, 'extra_room_ids' => [], 'is_double' => false,
                ];
                self::saveSlot($version, $data, null, $by);
                $created++;
            }
        });

        return $created;
    }

    // ---------------------------------------------------------------------
    // Internals
    // ---------------------------------------------------------------------

    /** @return array<string, mixed> */
    private static function slotAttributes(TimetableVersion $version, array $data): array
    {
        $day = (int) $data['day'];
        if ($day < 1 || $day > $version->cycle_days) {
            throw new SisRuleException(__('sis_timetable.import.bad_day', ['max' => $version->cycle_days]));
        }
        $period = Period::find($data['period_id']);
        if (! $period || $period->is_break) {
            throw new SisRuleException(__('sis_timetable.errors.period_break'));
        }
        if (! ClassGroup::whereKey($data['class_group_id'])->exists()) {
            throw new SisRuleException(__('sis_timetable.errors.unknown_group'));
        }
        $userId = $data['user_id'] ?? null;
        if ($userId && ! Structure::staffOptions()->contains('id', (int) $userId)) {
            throw new SisRuleException(__('sis_timetable.errors.teacher_not_staff'));
        }
        $extra = array_values(array_unique(array_map('intval', $data['extra_room_ids'] ?? [])));

        // Every room on the slot must be on this timetable's campus. importRows goes through here too.
        $roomIds = array_values(array_unique(array_filter(array_merge([(int) ($data['room_id'] ?? 0)], $extra))));
        if ($roomIds !== [] && Room::whereIn('id', $roomIds)->where('campus_id', $version->campus_id)->count() !== count($roomIds)) {
            throw new SisRuleException(__('sis_timetable.errors.room_not_campus'));
        }

        return [
            'school_id' => $version->school_id,
            'day' => $day,
            'period_id' => $period->id,
            'class_group_id' => (int) $data['class_group_id'],
            'room_id' => ! empty($data['room_id']) ? (int) $data['room_id'] : null,
            'extra_room_ids' => $extra ?: null,
            'user_id' => $userId ? (int) $userId : null,
            'is_double' => (bool) ($data['is_double'] ?? false),
        ];
    }

    /** @return array{id: int, day: int, period_id: int, class_group_id: int, room_id: ?int, room_ids: list<int>, user_id: ?int} */
    private static function slotRow(TimetableSlot $slot): array
    {
        $rooms = array_values(array_filter(array_merge([$slot->room_id], $slot->extra_room_ids ?? [])));

        return [
            'id' => $slot->id, 'day' => (int) $slot->day, 'period_id' => (int) $slot->period_id, 'class_group_id' => (int) $slot->class_group_id,
            'room_id' => $slot->room_id ? (int) $slot->room_id : null, 'room_ids' => array_map('intval', $rooms),
            'user_id' => $slot->user_id ? (int) $slot->user_id : null,
        ];
    }

    private static function clash(string $type, int $day, int $periodId, array $slotIds, int $count = 0, array $extra = []): array
    {
        return [
            'type' => $type, 'day' => $day, 'period_id' => $periodId, 'slot_ids' => array_values($slotIds), 'count' => $count,
            'message' => __('sis_timetable.clash.'.$type, ['count' => $count, 'day' => $day] + $extra),
        ];
    }

    private static function asOf(TimetableVersion $version): Carbon
    {
        return ($version->effective_from ?? Carbon::today())->copy()->startOfDay();
    }

    /** Lessons as rows for a date. Slots whose cycle day is not the date's cycle day are left out. */
    private static function entries(Collection|EloquentCollection $slots, Carbon $date): array
    {
        $cycle = [];
        $out = [];
        foreach ($slots as $slot) {
            $version = $slot->version;
            $cycle[$version->id] ??= self::cycleDay($date, $version);
            if ($cycle[$version->id] !== (int) $slot->day) {
                continue;
            }
            $period = self::periodFor($slot->period, $date, $version->campus_id);
            $out[] = [
                'slot_id' => $slot->id, 'day' => (int) $slot->day, 'class_group_id' => $slot->class_group_id,
                'class_group' => $slot->classGroup?->name, 'subject' => $slot->classGroup?->course?->subject?->displayName(),
                'period_id' => $period->id, 'period' => $period->name,
                'starts_at' => substr((string) $period->starts_at, 0, 5), 'ends_at' => substr((string) $period->ends_at, 0, 5),
                'room_id' => $slot->room_id, 'room' => $slot->room?->name, 'user_id' => $slot->user_id, 'teacher' => $slot->teacher?->name,
                'cover' => false,
            ];
        }

        return $out;
    }

    /** The period with the same position in the bell schedule that applies on the date (normal, Ramadan...). */
    private static function periodFor(Period $slotPeriod, Carbon $date, int $campusId): Period
    {
        $schedule = SchoolCalendar::scheduleFor($date, $campusId);
        if (! $schedule || $schedule->id === $slotPeriod->bell_schedule_id) {
            return $slotPeriod;
        }

        return Period::where('bell_schedule_id', $schedule->id)->where('sort', $slotPeriod->sort)->first() ?? $slotPeriod;
    }

    /** Rows of a version with labels, for compare: one row per lesson, with a key that ignores the id. */
    private static function labelled(TimetableVersion $version): array
    {
        return $version->slots()->with(['period', 'classGroup', 'room', 'teacher'])->get()->map(function (TimetableSlot $s) {
            $key = $s->day.'|'.$s->period_id.'|'.$s->class_group_id.'|'.($s->room_id ?? '').'|'.($s->user_id ?? '');

            return [
                'key' => $key, 'day' => (int) $s->day, 'period' => $s->period?->name,
                'class_group' => $s->classGroup?->name, 'room' => $s->room?->name, 'teacher' => $s->teacher?->name,
            ];
        })->all();
    }

    /** @return array<string, Period> periods of the campus's default schedule, by lower-case name */
    private static function periodsByKey(TimetableVersion $version): array
    {
        $schedule = SchoolCalendar::scheduleFor(self::asOf($version), $version->campus_id);
        if (! $schedule) {
            return [];
        }
        $out = [];
        foreach ($schedule->periods()->where('is_break', false)->get() as $period) {
            $out[strtolower($period->name)] = $period;
            $out[(string) $period->sort] ??= $period;
        }

        return $out;
    }
}
