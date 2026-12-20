<?php

namespace App\Services\Sis;

use App\Exceptions\NoAccess;
use App\Models\Section;
use App\Models\Sis\AttendanceCode;
use App\Models\Sis\AttendanceMark;
use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StaffAssignment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Daily registers (minimal core; lane B adds per-period, amendments with history, alerts).
 * Every student starts Present. A submitted register can only change with sis_attendance.amend.
 */
class Attendance
{
    /** Can this user open or fill in this section's register on that date? */
    public static function canTake(User $user, Section $section, Carbon $date): bool
    {
        if ($user->can('sis_attendance.amend')) {
            return true;
        }

        return $user->can('sis_attendance.take')
            && StaffAssignment::where('user_id', $user->id)->where('section_id', $section->id)->onDate($date->toDateString())->exists();
    }

    /** Can this user change marks on this register? Open ones follow canTake; submitted ones need amend. */
    public static function canChange(User $user, AttendanceRegister $register): bool
    {
        if ($register->status === 'submitted') {
            return $user->can('sis_attendance.amend');
        }

        return self::canTake($user, $register->section, $register->date);
    }

    /** Opens the register for a section and date, or returns the one already there. Seeds Present for the roster. */
    public static function open(Section $section, Carbon $date, User $by, string $session = 'day'): AttendanceRegister
    {
        Sis::assertEnabled();

        if (! self::canTake($by, $section, $date)) {
            throw new NoAccess('sis_attendance.take');
        }

        AttendanceCodes::forSchool($section->school_id);

        $register = AttendanceRegister::firstOrCreate(
            ['section_id' => $section->id, 'class_group_id' => null, 'date' => $date->toDateString(), 'session' => $session],
            ['school_id' => $section->school_id, 'status' => 'open']
        );
        self::seedMarks($register, $section, $date);

        return $register;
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

    /**
     * Saves marks: [['student_id' => int, 'code' => 'A', 'minutes' => ?int, 'reason' => ?string], ...].
     * A submitted register needs sis_attendance.amend. Changes to a submitted register are audited.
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
        $rosterIds = self::roster($register->section, $register->date)->pluck('id')->all();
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
                if ($register->status === 'submitted' && $mark->exists) {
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
        });

        if ($register->status === 'submitted' && $after !== []) {
            SisAudit::record('attendance.amend', $register, ['marks' => $before], ['marks' => $after], 'ui', $by);
        }
    }

    /** Marks the register submitted. Students added since it opened get Present first. */
    public static function submit(AttendanceRegister $register, User $by, array $changes = []): AttendanceRegister
    {
        Sis::assertEnabled();

        if ($register->status === 'submitted' && ! $by->can('sis_attendance.amend')) {
            throw new NoAccess('sis_attendance.amend');
        }
        if ($changes !== []) {
            self::saveMarks($register, $changes, $by);
        }

        self::seedMarks($register, $register->section, $register->date);
        $register->update(['status' => 'submitted', 'submitted_at' => now(), 'taken_by' => $by->id]);

        return $register->refresh();
    }

    /** Gives each roster student without a mark the Present code. Existing marks are never changed. */
    public static function seedMarks(AttendanceRegister $register, Section $section, Carbon $date): void
    {
        $present = AttendanceCode::where('code', 'P')->first();
        if (! $present) {
            return;
        }

        $marked = $register->marks()->pluck('student_id')->all();
        foreach (self::roster($section, $date) as $student) {
            if (! in_array($student->id, $marked, true)) {
                AttendanceMark::create([
                    'school_id' => $register->school_id, 'register_id' => $register->id,
                    'student_id' => $student->id, 'code_id' => $present->id,
                ]);
            }
        }
    }
}
