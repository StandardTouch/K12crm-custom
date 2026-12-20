<?php

namespace App\Services\Sis;

use App\Models\Sis\AttendanceMark;
use App\Models\Sis\AttendanceRegister;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Attendance summaries other lanes use. Only submitted registers count.
 * Present % is marks whose code counts as present, over all marks in the range.
 */
class AttendanceStats
{
    /**
     * @return array{present_pct: ?float, present: int, absent: int, late: int, excused: int, lates: int, total: int,
     *               calendar: array<string, string>, from: string, to: string}
     */
    public static function forStudent(Student $student, Carbon $from, Carbon $to): array
    {
        Sis::assertEnabled();

        $marks = AttendanceMark::with(['code:id,category,counts_present', 'register:id,date,session,status'])
            ->where('student_id', $student->id)
            ->whereHas('register', fn ($q) => $q->where('status', 'submitted')
                ->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString()))
            ->get();

        $total = $marks->count();
        $present = $marks->filter(fn (AttendanceMark $m) => (bool) $m->code?->counts_present)->count();
        $byCategory = $marks->groupBy(fn (AttendanceMark $m) => $m->code?->category ?? 'other')->map->count();

        // Day view for a calendar strip: the worst category recorded that day wins.
        $rank = ['absent' => 4, 'early_departure' => 3, 'late' => 2, 'excused' => 1, 'present' => 0];
        $calendar = $marks->groupBy(fn (AttendanceMark $m) => $m->register->date->toDateString())
            ->map(fn (Collection $day) => $day->map(fn (AttendanceMark $m) => $m->code?->category ?? 'present')
                ->sortByDesc(fn ($c) => $rank[$c] ?? 0)->first())
            ->all();

        return [
            'present_pct' => $total > 0 ? round(100 * $present / $total, 1) : null,
            'present' => $present,
            'absent' => (int) ($byCategory['absent'] ?? 0),
            'late' => (int) ($byCategory['late'] ?? 0),
            'excused' => (int) ($byCategory['excused'] ?? 0),
            'lates' => (int) ($byCategory['late'] ?? 0),
            'total' => $total,
            'calendar' => $calendar,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ];
    }

    /**
     * Absent marks in submitted registers, with no reason, no approved request covering them, and no
     * follow-up yet. Newest first.
     *
     * @return Collection<int, AttendanceMark>
     */
    public static function unexplained(Carbon $from, Carbon $to): Collection
    {
        Sis::assertEnabled();

        return AttendanceMark::with(['student:id,first_name,last_name,student_no', 'code:id,category', 'register.section:id,name', 'register.classGroup:id,name'])
            ->whereHas('code', fn ($q) => $q->where('category', 'absent'))
            ->whereNull('followed_up_at')
            ->where(fn ($q) => $q->whereNull('reason')->orWhere('reason', ''))
            ->whereHas('register', fn ($q) => $q->where('status', 'submitted')
                ->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString()))
            ->get()
            ->filter(fn (AttendanceMark $m) => $m->student && Attendance::approvedRequestFor($m->student, $m->register->date, $m->register->session) === null)
            ->sortByDesc(fn (AttendanceMark $m) => $m->register->date->toDateString())
            ->values();
    }
}
