<?php

namespace App\Services\Sis;

use App\Models\Grade;
use App\Models\School;
use App\Models\Sis\AttendanceMark;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StudentAccount;
use App\Models\Student;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Student portal accounts (SIS-15). Staff turn a login on for a student from their profile. The student signs in with
 * their student number and a password. A student sees only their own items. Grade 6 and above by default.
 */
class StudentPortal
{
    /** Lowest grade sort order that may have a portal login: the school setting, else the sort order of Grade 6. */
    public static function minGradeSort(?School $school = null): ?int
    {
        $saved = $school?->setting('sis.student_portal.min_grade_sort');
        if ($saved !== null && $saved !== '') {
            return (int) $saved;
        }

        $sort = Grade::where('name', 'Grade 6')->value('sort_order');

        return $sort === null ? null : (int) $sort;
    }

    /** Whether the student's current grade is high enough for a portal login. */
    public static function eligible(Student $student): bool
    {
        $min = self::minGradeSort(Tenant::school());
        $grade = $student->enrollments()->where('status', 'active')->with('grade:id,sort_order')->first()?->grade;

        return $min !== null && $grade !== null && (int) $grade->sort_order >= $min;
    }

    /**
     * Turns the login on (creating it if needed) with a new password. Returns the plain password, shown to staff once.
     */
    public static function enable(Student $student, User $by): string
    {
        Sis::assertEnabled();
        if (! self::eligible($student)) {
            throw new SisRuleException(__('sis_portal.error_not_eligible'));
        }
        $password = self::newPassword();
        $account = StudentAccount::firstOrNew(['student_id' => $student->id]);
        $existed = $account->exists;
        $account->forceFill([
            'school_id' => $student->school_id, 'username' => $student->student_no ?: 'S'.$student->id,
            'password' => Hash::make($password), 'enabled' => true,
        ])->save();

        SisAudit::record($existed ? 'portal.reenable' : 'portal.enable', $student, null, ['username' => $account->username, 'enabled' => true], 'ui', $by);

        return $password;
    }

    /** New password for an existing login. Returns the plain password. */
    public static function resetPassword(Student $student, User $by): string
    {
        Sis::assertEnabled();
        $account = StudentAccount::where('student_id', $student->id)->firstOrFail();
        $password = self::newPassword();
        $account->forceFill(['password' => Hash::make($password)])->save();
        SisAudit::record('portal.reset_password', $student, null, ['username' => $account->username], 'ui', $by);

        return $password;
    }

    public static function disable(Student $student, User $by): void
    {
        Sis::assertEnabled();
        StudentAccount::where('student_id', $student->id)->update(['enabled' => false]);
        SisAudit::record('portal.disable', $student, ['enabled' => true], ['enabled' => false], 'ui', $by);
    }

    /** Signs in by school slug, student number and password. Returns the account or null. */
    public static function attempt(string $schoolSlug, string $username, string $password): ?StudentAccount
    {
        $school = School::where('slug', $schoolSlug)->first();
        if (! $school || ! $school->sis_enabled) {
            return null;
        }

        $previous = Tenant::school();
        Tenant::set($school);
        try {
            $account = StudentAccount::where('username', $username)->where('enabled', true)->first();

            return $account && Hash::check($password, $account->password) ? $account : null;
        } finally {
            $previous ? Tenant::set($previous) : Tenant::clear();
        }
    }

    /**
     * The student's own home data: today's timetable (when lane A has it), published grades (when lane C has it),
     * and attendance this term from their marks.
     *
     * @return array<string, mixed>
     */
    public static function home(StudentAccount $account): array
    {
        $student = $account->student;
        $today = Carbon::today();
        $placement = SectionPlacement::with('section.grade:id,name')->where('student_id', $student->id)->onDate($today->toDateString())->first();
        $year = Sis::currentYear();

        return [
            'student' => [
                'name' => $student->fullName(),
                'preferredName' => $student->preferred_name,
                'studentNo' => $student->student_no,
                'grade' => $placement?->section?->grade?->name,
                'section' => $placement?->section?->name,
            ],
            'today' => $today->toDateString(),
            'timetable' => self::timetableToday($student, $today),
            'grades' => self::publishedGrades($student),
            'attendance' => self::attendanceThisTerm($student, $year?->starts_on, $today),
            'portfolio' => Portfolio::forStudent($student)->map(fn ($item) => [
                'id' => $item->id, 'title' => $item->title, 'status' => $item->status,
            ])->values()->all(),
        ];
    }

    /** Calls the lane A timetable when it exists. Empty until then. */
    private static function timetableToday(Student $student, Carbon $today): array
    {
        $class = 'App\\Services\\Sis\\Timetable';
        if (! class_exists($class) || ! method_exists($class, 'forStudent')) {
            return [];
        }

        return array_values((array) $class::forStudent($student, $today));
    }

    /** Calls the lane C results when they exist. Empty until then. */
    private static function publishedGrades(Student $student): array
    {
        $class = 'App\\Services\\Sis\\Results';
        if (! class_exists($class) || ! method_exists($class, 'publishedFor')) {
            return [];
        }

        return array_values((array) $class::publishedFor($student));
    }

    /** @return array{present: int, absent: int, total: int} */
    private static function attendanceThisTerm(Student $student, ?Carbon $from, Carbon $to): array
    {
        $marks = AttendanceMark::with('code:id,counts_present')
            ->where('student_id', $student->id)
            ->whereHas('register', fn ($q) => $q->whereBetween('date', [($from ?? $to->copy()->startOfYear())->toDateString(), $to->toDateString()]))
            ->get();

        $present = $marks->filter(fn (AttendanceMark $m) => (bool) $m->code?->counts_present)->count();

        return ['present' => $present, 'absent' => $marks->count() - $present, 'total' => $marks->count()];
    }

    private static function newPassword(): string
    {
        return Str::lower(Str::random(4)).random_int(1000, 9999);
    }
}
