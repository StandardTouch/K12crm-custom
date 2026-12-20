<?php

namespace App\Services\Sis;

use App\Models\Campus;
use App\Models\Sis\Enrollment;
use App\Models\Sis\LeadershipSnapshot;
use App\Models\Sis\StaffAssignment;
use App\Models\Section;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Leadership comparisons across campuses (SIS-31): enrolment, attendance, chronic absence (under 90%) and a monthly trend.
 * Campus-bound staff see only their campuses. Drill-down to sections follows SisPolicy: a teacher sees only sections where
 * they are assigned today. Snapshots freeze the numbers for inspection (SIS-32).
 */
class Leadership
{
    public const CHRONIC_BELOW = 90.0;

    /** @return array{campuses: list<array<string, mixed>>, trend: list<array<string, mixed>>} */
    public static function comparison(Carbon $from, Carbon $to, ?User $viewer = null): array
    {
        Sis::assertEnabled();
        $campusIds = $viewer ? SisPolicy::campusIds($viewer) : null;

        $campuses = Campus::orderBy('name')->when($campusIds !== null, fn ($q) => $q->whereIn('id', $campusIds))->get();
        $rows = $campuses->map(function (Campus $c) use ($from, $to) {
            $att = self::attendanceByStudent($from, $to, $c->id);
            $percents = $att->pluck('percent');

            return [
                'campusId' => $c->id,
                'campus' => $c->name,
                'enrolled' => Enrollment::where('campus_id', $c->id)->where('status', 'active')->count(),
                'attendance' => $att->isEmpty() ? null : round($att->sum('present') * 100 / max(1, $att->sum('total')), 1),
                'students' => $att->count(),
                'chronic' => $percents->filter(fn ($p) => $p < self::CHRONIC_BELOW)->count(),
            ];
        })->values()->all();

        return ['campuses' => $rows, 'trend' => self::trend($from, $to, $campusIds)];
    }

    /** Sections of one campus with attendance, limited by SisPolicy for the viewer. */
    public static function sections(Carbon $from, Carbon $to, int $campusId, ?User $viewer = null): array
    {
        Sis::assertEnabled();
        if ($viewer && ! SisPolicy::seesWholeSchool($viewer)) {
            $allowed = StaffAssignment::where('user_id', $viewer->id)->onDate(today()->toDateString())->whereNotNull('section_id')->pluck('section_id');
        }

        return Section::where('campus_id', $campusId)
            ->when(isset($allowed), fn ($q) => $q->whereIn('id', $allowed ?? []))
            ->orderBy('name')->get()->map(function (Section $s) use ($from, $to) {
                $row = DB::table('sis_attendance_marks as m')
                    ->join('sis_attendance_registers as r', 'r.id', '=', 'm.register_id')
                    ->join('sis_attendance_codes as c', 'c.id', '=', 'm.code_id')
                    ->where('r.section_id', $s->id)->whereBetween('r.date', [$from->toDateString(), $to->toDateString()])
                    ->selectRaw('COUNT(*) as total, SUM(CASE WHEN c.counts_present = 1 THEN 1 ELSE 0 END) as present')->first();

                return [
                    'sectionId' => $s->id,
                    'name' => $s->name,
                    'grade' => $s->grade?->name,
                    'attendance' => $row && $row->total ? round(100 * $row->present / $row->total, 1) : null,
                ];
            })->values()->all();
    }

    /** Snapshot of the key numbers for the last 30 days, frozen as JSON. */
    public static function snapshot(?User $by): LeadershipSnapshot
    {
        Sis::assertEnabled();
        $payload = self::comparison(today()->subDays(30), today());
        $payload['enrolledTotal'] = Enrollment::where('status', 'active')->count();
        $payload['range'] = ['from' => today()->subDays(30)->toDateString(), 'to' => today()->toDateString()];

        $snap = LeadershipSnapshot::create(['taken_at' => now(), 'payload' => $payload, 'created_by' => $by?->id]);
        SisAudit::record('leadership.snapshot', $snap, null, ['enrolled' => $payload['enrolledTotal']], 'ui', $by);

        return $snap;
    }

    /** Attendance per student on a campus over a range: total marks, present marks and percent. */
    private static function attendanceByStudent(Carbon $from, Carbon $to, int $campusId)
    {
        $schoolId = Tenant::id();

        return DB::table('sis_attendance_marks as m')
            ->join('sis_attendance_registers as r', 'r.id', '=', 'm.register_id')
            ->join('sections as sec', 'sec.id', '=', 'r.section_id')
            ->where('m.school_id', $schoolId)->where('sec.campus_id', $campusId)
            ->whereBetween('r.date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('m.student_id, COUNT(*) as total, SUM(CASE WHEN m.code_id IN (SELECT id FROM sis_attendance_codes WHERE counts_present = 1 AND school_id = ?) THEN 1 ELSE 0 END) as present', [$schoolId])
            ->groupBy('m.student_id')->get()
            ->map(fn ($row) => ['student_id' => $row->student_id, 'total' => (int) $row->total, 'present' => (int) $row->present,
                'percent' => $row->total ? 100 * $row->present / $row->total : 100.0]);
    }

    /** Monthly attendance percent over the range, school-wide or for the campuses the viewer may see. */
    private static function trend(Carbon $from, Carbon $to, ?array $campusIds): array
    {
        $schoolId = Tenant::id();

        return DB::table('sis_attendance_marks as m')
            ->join('sis_attendance_registers as r', 'r.id', '=', 'm.register_id')
            ->leftJoin('sections as sec', 'sec.id', '=', 'r.section_id')
            ->where('m.school_id', $schoolId)
            ->whereBetween('r.date', [$from->toDateString(), $to->toDateString()])
            ->when($campusIds !== null, fn ($q) => $q->whereIn('sec.campus_id', $campusIds))
            ->selectRaw("DATE_FORMAT(r.date, '%Y-%m') as month, COUNT(*) as total, SUM(CASE WHEN m.code_id IN (SELECT id FROM sis_attendance_codes WHERE counts_present = 1 AND school_id = ?) THEN 1 ELSE 0 END) as present", [$schoolId])
            ->groupBy('month')->orderBy('month')->get()
            ->map(fn ($row) => ['month' => $row->month, 'attendance' => $row->total ? round(100 * $row->present / $row->total, 1) : null])
            ->values()->all();
    }
}
