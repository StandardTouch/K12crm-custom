<?php

namespace App\Services\Sis;

use App\Exceptions\NoAccess;
use App\Models\Section;
use App\Models\Sis\AbsenceRequest;
use App\Models\Sis\AttendanceCode;
use App\Models\Sis\AttendanceMark;
use App\Models\Sis\AttendanceMarkChange;
use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\CoverAssignment;
use App\Models\Sis\Period;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StaffAssignment;
use App\Models\Student;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Registers for a section (daily, AM or PM) or for a class group and period.
 * Every student starts Present, or Excused when an approved absence request covers the day.
 * A submitted register can only change with sis_attendance.amend (within the user's campuses), or with
 * sis_attendance.amend_own on the user's own registers inside the school's edit window. Each changed code is kept in
 * sis_attendance_mark_changes with the reason (required on amend). Each save bumps the register version,
 * which the offline sync uses to spot changes made by someone else.
 */
class Attendance
{
    public const DEFAULT_AMEND_WINDOW_DAYS = 7;

    /** Days after the register date that a teacher may still correct their own submitted register. */
    public static function amendWindowDays(): int
    {
        return (int) (Tenant::school()?->setting('sis.attendance.amend_window_days', self::DEFAULT_AMEND_WINDOW_DAYS) ?? self::DEFAULT_AMEND_WINDOW_DAYS);
    }

    private static function inCampus(User $user, ?int $campusId): bool
    {
        $ids = SisPolicy::campusIds($user);

        return $ids === null || in_array((int) $campusId, $ids, true);
    }

    /** Can this user correct a submitted register? */
    public static function canAmend(User $user, AttendanceRegister $register): bool
    {
        if ($user->can('sis_attendance.amend')) {
            $campusId = $register->class_group_id ? $register->classGroup?->campus_id : $register->section?->campus_id;

            return self::inCampus($user, $campusId);
        }
        if (! $user->can('sis_attendance.amend_own')) {
            return false;
        }

        $column = $register->class_group_id ? 'class_group_id' : 'section_id';
        $assigned = StaffAssignment::where('user_id', $user->id)->where($column, $register->class_group_id ?: $register->section_id)
            ->onDate($register->date->toDateString())->exists();

        return $assigned && $register->date->copy()->startOfDay()->gte(Carbon::today()->subDays(self::amendWindowDays()));
    }

    /** Can this user open or fill in this section's register on that date? */
    public static function canTake(User $user, Section $section, Carbon $date): bool
    {
        if ($user->can('sis_attendance.amend')) {
            return self::inCampus($user, $section->campus_id);
        }

        return $user->can('sis_attendance.take')
            && StaffAssignment::where('user_id', $user->id)->where('section_id', $section->id)->onDate($date->toDateString())->exists();
    }

    /** Is this user set to cover a lesson of this group on the date (and in this period, when given)? */
    public static function covers(User $user, ClassGroup $group, Carbon $date, ?int $periodId = null): bool
    {
        if (! $user->can('sis_attendance.take')) {
            return false;
        }
        $sort = $periodId ? Period::find($periodId)?->sort : null;
        if ($periodId && $sort === null) {
            return false;
        }

        return CoverAssignment::where('cover_user_id', $user->id)->whereDate('date', $date->toDateString())
            ->whereHas('slot', function ($q) use ($group, $sort) {
                $q->where('class_group_id', $group->id);
                if ($sort !== null) {
                    $q->whereHas('period', fn ($p) => $p->where('sort', $sort));
                }
            })->exists();
    }

    /** Can this user take the register for a class group on that date (own class, or a covered lesson)? */
    public static function canTakeGroup(User $user, ClassGroup $group, Carbon $date, ?int $periodId = null): bool
    {
        if ($user->can('sis_attendance.amend')) {
            return self::inCampus($user, $group->campus_id);
        }

        return ($user->can('sis_attendance.take')
            && StaffAssignment::where('user_id', $user->id)->where('class_group_id', $group->id)->onDate($date->toDateString())->exists())
            || self::covers($user, $group, $date, $periodId);
    }

    /** Can this user change marks on this register? Open ones follow take rights; submitted ones follow canAmend. */
    public static function canChange(User $user, AttendanceRegister $register): bool
    {
        if ($register->status === 'submitted') {
            return self::canAmend($user, $register);
        }

        if ($register->class_group_id) {
            return self::canTakeGroup($user, $register->classGroup, $register->date, $register->period_id);
        }

        return self::canTake($user, $register->section, $register->date);
    }

    /** Opens the register for a section and date, or returns the one already there. Seeds the roster. */
    public static function open(Section $section, Carbon $date, User $by, string $session = 'day'): AttendanceRegister
    {
        Sis::assertEnabled();

        if (! self::canTake($by, $section, $date)) {
            throw new NoAccess('sis_attendance.take');
        }

        AttendanceCodes::forSchool($section->school_id);

        $keys = ['section_id' => $section->id, 'class_group_id' => null, 'date' => $date->toDateString(), 'session' => $session];
        $register = AttendanceRegister::where($keys)->first();
        if (! $register) {
            self::assertCanOpenOn($date, $section->campus_id);
            $register = AttendanceRegister::firstOrCreate($keys, ['school_id' => $section->school_id, 'status' => 'open']);
        }
        self::seedMarks($register, $section, $date);

        return $register;
    }

    /** Opens the register for a class group in one period of one day. */
    public static function openPeriod(ClassGroup $group, Period $period, Carbon $date, User $by): AttendanceRegister
    {
        Sis::assertEnabled();

        if (! self::canTakeGroup($by, $group, $date, $period->id)) {
            throw new NoAccess('sis_attendance.take');
        }

        AttendanceCodes::forSchool($group->school_id);

        $keys = ['section_id' => null, 'class_group_id' => $group->id, 'date' => $date->toDateString(), 'session' => AttendanceSchemes::periodSession($period)];
        $register = AttendanceRegister::where($keys)->first();
        if (! $register) {
            self::assertCanOpenOn($date, $group->campus_id);
            $register = AttendanceRegister::firstOrCreate($keys, ['school_id' => $group->school_id, 'period_id' => $period->id, 'status' => 'open']);
        }
        self::seedMarks($register, null, $date);

        return $register;
    }

    /** A new register is only for today or a past day on which the campus is open. */
    private static function assertCanOpenOn(Carbon $date, ?int $campusId): void
    {
        if ($date->toDateString() > Carbon::now(AttendanceSchemes::timezone())->toDateString()) {
            throw new SisRuleException(__('sis_attendance.error_future_date'));
        }
        if ($reason = SchoolCalendar::closedReason($date, $campusId)) {
            throw new SisRuleException(__('sis_attendance.error_not_school_day', ['reason' => $reason]));
        }
    }

    /** The students on a section's roster for a date. */
    public static function roster(Section $section, Carbon $date): Collection
    {
        return SectionPlacement::with('student')->where('section_id', $section->id)->onDate($date->toDateString())
            ->get()
            ->map(fn (SectionPlacement $p) => $p->student)
            ->filter()
            ->sortBy(fn (Student $s) => mb_strtolower($s->first_name.' '.$s->last_name))
            ->values();
    }

    /** The students a register covers: its class group members for a period register, else the section roster. */
    public static function rosterFor(AttendanceRegister $register, Carbon $date): Collection
    {
        if ($register->class_group_id) {
            return ClassGroupMember::with('student')->where('class_group_id', $register->class_group_id)->onDate($date->toDateString())
                ->get()
                ->map(fn (ClassGroupMember $m) => $m->student)
                ->filter()
                ->sortBy(fn (Student $s) => mb_strtolower($s->first_name.' '.$s->last_name))
                ->values();
        }

        return self::roster($register->section, $date);
    }

    /**
     * Saves marks: [['student_id' => int, 'code' => 'A', 'minutes' => ?int, 'reason' => ?string], ...].
     * A submitted register needs sis_attendance.amend, and a changed code needs a reason. Each change to a
     * submitted register is written to the mark history and the audit log.
     *
     * @param  list<array{student_id: int, code: string, minutes?: ?int, reason?: ?string}>  $changes
     */
    public static function saveMarks(AttendanceRegister $register, array $changes, User $by): void
    {
        Sis::assertEnabled();

        if (! self::canChange($by, $register)) {
            throw new NoAccess($register->status === 'submitted' ? 'sis_attendance.amend' : 'sis_attendance.take');
        }

        $codes = AttendanceCode::all()->keyBy('code');
        $rosterIds = self::rosterFor($register, $register->date)->pluck('id')->all();
        $before = [];
        $after = [];

        DB::transaction(function () use ($register, $changes, $by, $codes, $rosterIds, &$before, &$after) {
            foreach ($changes as $change) {
                $studentId = (int) $change['student_id'];
                if (! in_array($studentId, $rosterIds, true)) {
                    throw new SisRuleException(__('sis_attendance.error_not_on_roster'));
                }
                $code = $codes->get($change['code']);
                if (! $code) {
                    throw new SisRuleException(__('sis_attendance.error_unknown_code'));
                }

                $mark = AttendanceMark::firstOrNew(['register_id' => $register->id, 'student_id' => $studentId]);
                // An inactive code stays on marks that already have it, but cannot be newly chosen.
                if (! $code->is_active && (int) $mark->code_id !== (int) $code->id) {
                    throw new SisRuleException(__('sis_attendance.error_unknown_code'));
                }
                $oldCodeId = $mark->exists ? $mark->code_id : null;
                $amending = $register->status === 'submitted' && $mark->exists;

                if ($amending && (int) $oldCodeId !== (int) $code->id) {
                    $reason = trim((string) ($change['reason'] ?? ''));
                    if ($reason === '') {
                        throw new SisRuleException(__('sis_attendance.error_reason_required'));
                    }
                    AttendanceMarkChange::create([
                        'school_id' => $register->school_id, 'mark_id' => $mark->id, 'old_code_id' => $oldCodeId,
                        'new_code_id' => $code->id, 'reason' => mb_substr($reason, 0, 255), 'user_id' => $by->id, 'created_at' => now(),
                    ]);
                    $before[$studentId] = $mark->code?->code;
                    $after[$studentId] = $code->code;
                }

                $mark->fill([
                    'school_id' => $register->school_id,
                    'code_id' => $code->id,
                    'minutes' => $code->category === 'late' ? ($change['minutes'] ?? null) : null,
                    'reason' => $change['reason'] ?? null,
                ])->save();
            }
            $register->increment('version');
        });

        if ($register->status === 'submitted' && $after !== []) {
            SisAudit::record('attendance.amend', $register, ['marks' => $before], ['marks' => $after], 'ui', $by);
        }
    }

    /** Marks the register submitted. Students added since it opened get their starting code first. */
    public static function submit(AttendanceRegister $register, User $by, array $changes = []): AttendanceRegister
    {
        Sis::assertEnabled();

        if ($register->status === 'submitted' && ! self::canAmend($by, $register)) {
            throw new NoAccess('sis_attendance.amend');
        }
        if ($changes !== []) {
            self::saveMarks($register, $changes, $by);
        }

        self::seedMarks($register, $register->section, $register->date);
        $register->update(['status' => 'submitted', 'submitted_at' => now(), 'taken_by' => $by->id]);
        $register->increment('version');

        return $register->refresh();
    }

    /**
     * Gives each roster student without a mark a starting code: Excused when an approved absence request
     * covers the date and session, else Present. Existing marks are never changed.
     */
    public static function seedMarks(AttendanceRegister $register, ?Section $section, Carbon $date): void
    {
        $present = AttendanceCode::where('code', 'P')->first();
        $excused = AttendanceCode::where('category', 'excused')->orderBy('sort')->first();
        if (! $present) {
            return;
        }

        $marked = $register->marks()->pluck('student_id')->all();
        foreach (self::rosterFor($register, $date) as $student) {
            if (in_array($student->id, $marked, true)) {
                continue;
            }
            $request = $excused ? self::approvedRequestFor($student, $date, $register->session) : null;
            AttendanceMark::create([
                'school_id' => $register->school_id, 'register_id' => $register->id,
                'student_id' => $student->id, 'code_id' => $request ? $excused->id : $present->id,
                'reason' => $request?->reason,
            ]);
        }
    }

    /** An approved absence request that covers this student, date and session, or null. */
    public static function approvedRequestFor(Student $student, Carbon $date, string $session): ?AbsenceRequest
    {
        $sessions = $session === 'day' || AttendanceSchemes::isPeriodSession($session) ? ['all'] : ['all', $session];

        return AbsenceRequest::where('student_id', $student->id)->where('status', 'approved')
            ->whereIn('sessions', $sessions)
            ->whereDate('date_from', '<=', $date->toDateString())->whereDate('date_to', '>=', $date->toDateString())
            ->first();
    }
}
