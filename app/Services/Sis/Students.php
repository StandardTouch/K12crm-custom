<?php

namespace App\Services\Sis;

use App\Models\Application;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Section;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\Enrollment;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StudentGuardian;
use App\Models\Student;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Student records: guardians per child, direct registration (SIS-04) and section placement (moves keep history). */
class Students
{
    /** Student column => application answer keys, first filled one wins. */
    public const APPLICATION_FIELDS = [
        'first_name' => ['student_first_name', 'first_name'],
        'last_name' => ['student_last_name', 'last_name'],
        'first_name_ar' => ['student_first_name_ar', 'first_name_ar'],
        'last_name_ar' => ['student_last_name_ar', 'last_name_ar'],
        'gender' => ['gender', 'student_gender'],
        'nationality' => ['nationality'],
        'id_type' => ['id_type'],
        'national_id' => ['national_id'],
        'passport_no' => ['passport_no'],
        'previous_school' => ['previous_school'],
        'date_of_birth' => ['date_of_birth'],
    ];

    /** A new enrolment starts today, or on the first day of the year when the year has not started. */
    public static function startDateFor(AcademicYear $year): Carbon
    {
        return Carbon::today()->lt($year->starts_on) ? $year->starts_on->copy() : Carbon::today();
    }

    /**
     * Copies identity answers from the application form into blank student fields. Never overwrites.
     * The audit row holds field names only, never values.
     *
     * @return list<string> the columns that were filled
     */
    public static function fillFromApplication(Student $student, Application $app): array
    {
        $answers = $app->answers ?? [];
        $copied = [];

        foreach (self::APPLICATION_FIELDS as $column => $keys) {
            if (! blank($student->{$column})) {
                continue;
            }

            $value = null;
            foreach ($keys as $key) {
                $answer = $answers[$key] ?? null;
                if (is_scalar($answer) && trim((string) $answer) !== '') {
                    $value = trim((string) $answer);
                    break;
                }
            }
            if ($value === null) {
                continue;
            }

            if ($column === 'gender') {
                $gender = Str::lower($value);
                $value = match (true) {
                    in_array($gender, ['male', 'm', 'boy', 'ذكر'], true) => 'male',
                    in_array($gender, ['female', 'f', 'girl', 'أنثى'], true) => 'female',
                    default => null,
                };
            } elseif ($column === 'id_type') {
                if (! in_array($value, CountryRules::idTypes((string) School::find($student->school_id)?->country), true)) {
                    $value = null;
                }
            } elseif ($column === 'date_of_birth') {
                try {
                    $value = Carbon::parse($value)->toDateString();
                } catch (\Throwable) {
                    $value = null;
                }
            } else {
                $value = Str::limit($value, $column === 'nationality' ? 60 : 255, '');
            }

            if ($value === null) {
                continue;
            }

            $student->{$column} = $value;
            $copied[] = $column;
        }

        if ($copied) {
            $student->save();
            SisAudit::record('student.identity_from_application', $student, null, ['fields' => $copied, 'application_id' => $app->id], 'system');
        }

        return $copied;
    }

    /**
     * Seats taken in a section on a date. sections.enrolled counts admissions seats already sold,
     * so the higher of that and the placements is used.
     */
    public static function seatsUsed(Section $section, string $date, ?int $exceptStudentId = null): int
    {
        $placed = SectionPlacement::where('section_id', $section->id)->onDate($date)
            ->when($exceptStudentId, fn ($q) => $q->where('student_id', '!=', $exceptStudentId))
            ->count();

        return max($placed, (int) $section->enrolled);
    }

    /** Why this section cannot take this enrolment (campus, grade or year), or null when it can. */
    public static function sectionProblem(Section $section, Enrollment $enrollment): ?string
    {
        if ((int) $section->campus_id !== (int) $enrollment->campus_id) {
            return __('sis_students.error_section_campus');
        }
        if ((int) $section->grade_id !== (int) $enrollment->grade_id) {
            return __('sis_students.error_section_grade', ['section' => $section->name]);
        }
        if ($section->academic_year_id !== null) {
            return (int) $section->academic_year_id === (int) $enrollment->academic_year_id ? null : __('sis_students.error_section_year');
        }
        $year = AcademicYear::find($enrollment->academic_year_id);

        return $year && (int) $section->academic_year === (int) $year->starts_on->year ? null : __('sis_students.error_section_year');
    }

    /** Gives every guardian of the child's family a per-child link, once. Never overwrites an existing link. */
    public static function linkGuardians(Student $student): void
    {
        Sis::assertEnabled();

        Guardian::where('family_id', $student->family_id)->orderBy('id')->get()->each(function (Guardian $guardian) use ($student) {
            StudentGuardian::firstOrCreate(
                ['student_id' => $student->id, 'guardian_id' => $guardian->id],
                [
                    'school_id' => $student->school_id,
                    'relationship' => $guardian->relationship ?: 'Parent',
                    'can_view' => (bool) $guardian->can_view,
                    'priority' => $guardian->is_primary ? 1 : 2,
                ]
            );
        });
    }

    /**
     * Direct registration of an approved student (SIS-04): family (existing or new), guardian, identity and
     * enrollment in one transaction. Source is direct, so there is no application.
     *
     * @param  array<string, mixed>  $data
     */
    public static function registerDirect(array $data, User $by): Student
    {
        Sis::assertEnabled();

        return DB::transaction(function () use ($data, $by) {
            $school = Tenant::school();
            $campusId = (int) $data['campus_id'];
            $year = Sis::currentYear($campusId);
            if (! $year) {
                throw new SisRuleException(__('sis_students.error_no_active_year'));
            }

            $family = $data['family_id']
                ? Family::findOrFail($data['family_id'])
                : Family::create([
                    'name' => $data['family_name'], 'primary_phone' => $data['guardian_phone'] ?? null,
                    'primary_email' => $data['guardian_email'] ?? null,
                ]);

            if (! $data['family_id']) {
                Guardian::create([
                    'family_id' => $family->id, 'name' => $data['guardian_name'], 'relationship' => $data['guardian_relationship'] ?? 'Parent',
                    'phone' => $data['guardian_phone'] ?? null, 'email' => $data['guardian_email'] ?? null,
                    'is_primary' => true, 'can_view' => true,
                ]);
            }

            $student = Student::create([
                'family_id' => $family->id,
                'student_no' => StudentNumbers::next($school),
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'first_name_ar' => $data['first_name_ar'] ?? null,
                'last_name_ar' => $data['last_name_ar'] ?? null,
                'date_of_birth' => $data['date_of_birth'],
                'gender' => $data['gender'] ?? null,
                'nationality' => $data['nationality'] ?? null,
                'id_type' => $data['id_type'] ?? null,
                'national_id' => $data['national_id'] ?? null,
                'sis_status' => 'active',
                'is_demo' => false,
            ]);

            self::linkGuardians($student);

            $startsOn = self::startDateFor($year);
            $enrollment = Enrollment::create([
                'school_id' => $student->school_id, 'student_id' => $student->id, 'academic_year_id' => $year->id,
                'campus_id' => $campusId, 'grade_id' => (int) $data['grade_id'], 'status' => 'active',
                'starts_on' => $startsOn, 'source' => 'direct', 'is_demo' => false,
            ]);

            if (! empty($data['section_id'])) {
                $section = Section::findOrFail($data['section_id']);
                SectionPlacement::create([
                    'school_id' => $student->school_id, 'enrollment_id' => $enrollment->id, 'student_id' => $student->id,
                    'section_id' => $section->id, 'starts_on' => $startsOn,
                ]);
            }

            SisAudit::record('student.register', $student, null, [
                'student_no' => $student->student_no, 'enrollment_id' => $enrollment->id, 'source' => 'direct',
                'duplicate_override' => $data['duplicate_reason'] ?? null,
            ], 'ui', $by);

            return $student->refresh();
        });
    }

    /**
     * Students that may already be this child. The candidate is never saved, and the
     * global school scope keeps the search inside the school.
     */
    public static function possibleDuplicates(array $data): \Illuminate\Support\Collection
    {
        $candidate = new Student([
            'family_id' => $data['family_id'] ?? null,
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'date_of_birth' => $data['date_of_birth'],
            'national_id' => $data['national_id'] ?? null,
        ]);

        return Handoffs::matches($candidate, true);
    }

    /**
     * Places a student in a section from a date. Closes the open placement the day before, and opens the new one.
     * Old registers stay on the old section, so their marks do not move.
     */
    public static function place(Student $student, Section $section, Carbon $date, User $by, ?string $reason = null): SectionPlacement
    {
        Sis::assertEnabled();

        return DB::transaction(function () use ($student, $section, $date, $by, $reason) {
            $enrollment = Enrollment::where('student_id', $student->id)->where('status', 'active')
                ->where('starts_on', '<=', $date)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $date))
                ->orderByDesc('starts_on')->first();
            if (! $enrollment) {
                throw new SisRuleException(__('sis_students.error_no_enrollment'));
            }

            // The row lock keeps the seat count right when two people place at once.
            $section = Section::whereKey($section->id)->lockForUpdate()->firstOrFail();
            if ($problem = self::sectionProblem($section, $enrollment)) {
                throw new SisRuleException($problem);
            }

            $open = SectionPlacement::where('student_id', $student->id)->onDate($date->toDateString())->lockForUpdate()->first();
            $before = $open ? ['section_id' => $open->section_id, 'starts_on' => $open->starts_on->toDateString()] : null;

            if ($open && $open->section_id === $section->id) {
                return $open;
            }

            $over = self::seatsUsed($section, $date->toDateString(), $student->id) >= (int) $section->max_seats;
            if ($over && blank($reason)) {
                throw new SisRuleException(__('sis_students.error_section_full', ['name' => $section->name, 'max' => $section->max_seats]));
            }

            if ($open && $open->starts_on->gt($date)) {
                throw new SisRuleException(__('sis_students.error_date_before_placement'));
            }

            if ($open && $open->starts_on->equalTo($date)) {
                $open->update(['section_id' => $section->id]);
                $placement = $open->refresh();
            } else {
                if ($open) {
                    $open->update(['ends_on' => $date->copy()->subDay()->toDateString()]);
                }
                $placement = SectionPlacement::create([
                    'school_id' => $student->school_id, 'enrollment_id' => $enrollment->id, 'student_id' => $student->id,
                    'section_id' => $section->id, 'starts_on' => $date->toDateString(),
                ]);
            }

            SisAudit::record('student.place', $student, $before, ['section_id' => $section->id, 'starts_on' => $date->toDateString(), 'reason' => $reason, 'over_capacity' => $over], 'ui', $by);

            return $placement;
        });
    }
}
