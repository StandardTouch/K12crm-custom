<?php

namespace App\Services\Sis;

use App\Models\Sis\AuthorityProfile;
use App\Models\Sis\Enrollment;
use App\Models\Sis\LifecycleEvent;
use App\Models\Student;
use App\Services\Sis\Authorities\AuthorityLayout;
use Illuminate\Support\Carbon;
use App\Models\Grade;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Registrar reports (SIS-18): the enrolment register on a date, attendance summaries for a range, withdrawals,
 * campus totals, and the country "required fields" check per authority profile.
 */
class Registrar
{
    /**
     * Enrolments in force on a date (started on or before it, not ended before it), by campus and grade.
     *
     * @return array{total: int, byCampus: array, byGrade: array, rows: list<array<string, mixed>>}
     */
    public static function register(Carbon $date, ?int $campusId = null, ?int $gradeId = null): array
    {
        Sis::assertEnabled();

        $rows = Enrollment::with(['student:id,student_no,first_name,last_name', 'grade:id,name,sort_order', 'campus:id,name'])
            ->where('starts_on', '<=', $date->toDateString())
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $date->toDateString()))
            ->whereIn('status', ['active', 'completed', 'withdrawn', 'transferred', 'graduated', 'pending'])
            ->when($campusId, fn ($q) => $q->where('campus_id', $campusId))
            ->when($gradeId, fn ($q) => $q->where('grade_id', $gradeId))
            ->orderBy('campus_id')->orderBy('grade_id')->orderBy('id')
            ->get();

        $byCampus = $rows->groupBy(fn (Enrollment $e) => $e->campus?->name ?? '-')->map->count();
        $byGrade = $rows->groupBy(fn (Enrollment $e) => $e->grade?->name ?? '-')->map->count();

        return [
            'total' => $rows->count(),
            'byCampus' => $byCampus->all(),
            'byGrade' => $byGrade->all(),
            'rows' => $rows->map(fn (Enrollment $e) => [
                'enrollmentId' => $e->id,
                'studentId' => $e->student_id,
                'studentNo' => $e->student?->student_no,
                'name' => $e->student?->fullName(),
                'campus' => $e->campus?->name,
                'grade' => $e->grade?->name,
                'startsOn' => $e->starts_on?->toDateString(),
                'internalStatus' => $e->status,
                'authorityStatus' => $e->authority_status,
                'authorityRef' => $e->authority_ref,
            ])->values()->all(),
        ];
    }

    /**
     * Attendance per student (or per grade) over a range. A mark counts as present when its code counts as present.
     * Computed from the marks directly, so it works before any other attendance report exists.
     *
     * @return list<array{key: string, name: string, total: int, present: int, absent: int, percent: float|null}>
     */
    public static function attendance(Carbon $from, Carbon $to, string $by = 'student', ?int $campusId = null): array
    {
        Sis::assertEnabled();

        $schoolId = Tenant::id();
        $byGrade = $by === 'grade';
        $rows = DB::table('sis_attendance_marks as m')
            ->join('sis_attendance_registers as r', 'r.id', '=', 'm.register_id')
            ->join('students as s', 's.id', '=', 'm.student_id')
            ->leftJoin('sections as sec', 'sec.id', '=', 'r.section_id')
            ->where('m.school_id', $schoolId)
            ->whereBetween('r.date', [$from->toDateString(), $to->toDateString()])
            ->when($campusId, fn ($q) => $q->where('sec.campus_id', $campusId))
            ->selectRaw(
                ($byGrade ? 'sec.grade_id' : 'm.student_id').' as k, '
                .($byGrade ? 'NULL' : 'MAX(s.student_no)').' as student_no, '
                .($byGrade ? 'NULL' : "MAX(CONCAT(s.first_name, ' ', s.last_name))").' as name, '
                .'COUNT(*) as total, SUM(CASE WHEN m.code_id IN (SELECT id FROM sis_attendance_codes WHERE counts_present = 1 AND school_id = ?) THEN 1 ELSE 0 END) as present',
                [$schoolId]
            )
            ->groupBy('k')
            ->get();

        $gradeNames = $byGrade ? Grade::whereIn('id', $rows->pluck('k')->filter())->pluck('name', 'id') : collect();

        return $rows->map(fn ($row) => [
            'key' => (string) $row->k,
            'name' => $byGrade ? (string) ($gradeNames[$row->k] ?? __('ui.registrar.grade', ['grade' => $row->k])) : (string) $row->name,
            'studentNo' => $row->student_no,
            'total' => (int) $row->total,
            'present' => (int) $row->present,
            'absent' => (int) $row->total - (int) $row->present,
            'percent' => $row->total ? round(100 * $row->present / $row->total, 1) : null,
        ])->sortBy('name')->values()->all();
    }

    /** Withdrawals, transfers out and graduations in a range, with the reason and whether a leaving letter was asked for. */
    public static function withdrawals(Carbon $from, Carbon $to): array
    {
        Sis::assertEnabled();

        return LifecycleEvent::with('student:id,student_no,first_name,last_name')
            ->whereIn('type', ['withdraw', 'graduate', 'transfer'])
            ->whereBetween('effective_on', [$from->toDateString(), $to->toDateString()])
            ->orderBy('effective_on')->get()
            ->map(fn (LifecycleEvent $e) => [
                'date' => $e->effective_on->toDateString(),
                'type' => $e->type,
                'studentNo' => $e->student?->student_no,
                'name' => $e->student?->fullName(),
                'reason' => $e->reason,
                'leavingLetter' => $e->leaving_letter,
            ])->values()->all();
    }

    /**
     * Students in a campus whose record lacks a field the campus's authority asks for. Campus profile first, then
     * the school's default profile for that campus country (no profile means no checks).
     *
     * @return array{authority: string|null, label: string|null, students: list<array<string, mixed>>}
     */
    public static function requiredFieldChecks(?int $campusId = null): array
    {
        Sis::assertEnabled();

        $profile = AuthorityProfile::where('is_active', true)
            ->when($campusId, fn ($q) => $q->where('campus_id', $campusId), fn ($q) => $q->whereNull('campus_id'))
            ->orderBy('effective_from', 'desc')->first();
        $authority = $profile?->authority ?? 'other';
        $layout = AuthorityLayout::for($authority);

        $enrollments = Enrollment::with(['student.guardians', 'grade', 'campus', 'placements.section'])
            ->where('status', 'active')
            ->when($campusId, fn ($q) => $q->where('campus_id', $campusId))
            ->orderBy('id')->get();

        $students = $enrollments->map(function (Enrollment $e) use ($layout) {
            $missing = $layout->missing($e);

            return $missing ? [
                'enrollmentId' => $e->id,
                'studentId' => $e->student_id,
                'studentNo' => $e->student?->student_no,
                'name' => $e->student?->fullName(),
                'missing' => $missing,
            ] : null;
        })->filter()->values()->all();

        return ['authority' => $authority, 'label' => $layout->label(), 'students' => $students];
    }

    /** Campus totals for a date: active enrolments per campus. Used by the campus card on the registrar page. */
    public static function campusTotals(Carbon $date): array
    {
        return collect(self::register($date)['byCampus'])->map(fn ($n, $name) => ['campus' => $name, 'count' => $n])->values()->all();
    }
}
