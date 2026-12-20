<?php

namespace App\Services\Sis\Demo;

use App\Models\Family;
use App\Models\Guardian;
use App\Models\Section;
use App\Models\School;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\AttendanceMark;
use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\Enrollment;
use App\Models\Sis\Handoff;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StaffAssignment;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\AttendanceCodes;
use App\Services\Sis\Handoffs;
use App\Services\Sis\Sis;
use App\Services\Sis\SisSections;
use App\Services\Sis\StudentNumbers;
use App\Services\Sis\Students;
use Illuminate\Support\Carbon;

/**
 * Demo students for SIS (order 20, after the years). Idempotent: running it again adds nothing new.
 *  - Enrolled applications go through the handoff (approved).
 *  - Each used section gets 8 to 12 students, some with Arabic names, added as direct entries.
 *  - The demo Teacher leads two sections and the demo Homeroom teacher leads two more, if those users exist.
 *  - Submitted registers for the last five school days (Mon to Fri in the UAE, Sun to Thu in Saudi Arabia).
 */
class StudentsDemo implements SisDemoPart
{
    private const EN_FIRST = ['Omar', 'Lina', 'Yusuf', 'Hana', 'Adam', 'Sara', 'Khalid', 'Maya', 'Rayan', 'Noor', 'Ali', 'Layla'];

    private const EN_LAST = ['Khalid', 'Saeed', 'Hassan', 'Nasser', 'Rashid', 'Mansour', 'Aziz', 'Qasim'];

    private const AR_FIRST = ['عمر', 'لينا', 'يوسف', 'هنا', 'آدم', 'سارة', 'خالد', 'مايا', 'ريان', 'نور', 'علي', 'ليلى'];

    private const AR_LAST = ['خالد', 'سعيد', 'حسن', 'ناصر', 'راشد', 'منصور', 'عزيز', 'قاسم'];

    public function order(): int
    {
        return 20;
    }

    public function load(School $school): void
    {
        $year = Sis::currentYear();
        if (! $year) {
            return;
        }

        $this->handoffs();
        $sections = $this->sections($school, $year);
        $this->students($school, $year, $sections);
        $this->teachers($year, $sections);
        $this->registers($school, $year, $sections);
    }

    /** Every enrolled application goes through the handoff, approved. Matches stop in review, as they should. */
    private function handoffs(): void
    {
        Handoffs::queueExisting();
        Handoff::where('status', 'waiting')->orderBy('id')->get()->each(fn (Handoff $h) => Handoffs::approve($h, null));
    }

    /**
     * Sections of the year for each campus and grade that has enrolments. Existing sections are reused.
     *
     * @return \Illuminate\Support\Collection<int, Section>
     */
    private function sections(School $school, AcademicYear $year)
    {
        $admissionsYear = (int) $year->starts_on->format('Y');
        $pairs = Enrollment::where('status', 'active')->where('academic_year_id', $year->id)
            ->select('campus_id', 'grade_id')->distinct()->get()
            ->map(fn ($e) => (object) ['campus_id' => $e->campus_id, 'grade_id' => $e->grade_id]);

        // Few or no enrolled applications in the demo: also fill four grades on the first campus
        // (a young grade, two middle ones and one from Grade 6 up, so the student portal has users).
        if ($pairs->count() < 4) {
            $campus = \App\Models\Campus::orderBy('id')->first();
            $grades = \App\Models\Grade::orderBy('sort_order')->get()->values();
            if ($campus && $grades->isNotEmpty()) {
                $last = $grades->count() - 1;
                foreach (array_unique([min(2, $last), min(4, $last), min(7, $last), min(9, $last)]) as $i) {
                    $pairs->push((object) ['campus_id' => $campus->id, 'grade_id' => $grades[$i]->id]);
                }
                $pairs = $pairs->unique(fn ($p) => $p->campus_id.'-'.$p->grade_id)->values();
            }
        }

        return $pairs->flatMap(function (object $pair) use ($school, $year, $admissionsYear) {
            return collect(['A', 'B'])->map(function (string $name) use ($school, $year, $admissionsYear, $pair) {
                $section = Section::firstOrCreate(
                    ['school_id' => $school->id, 'campus_id' => $pair->campus_id, 'grade_id' => $pair->grade_id, 'academic_year' => $admissionsYear, 'name' => $name],
                    ['max_seats' => 24, 'enrolled' => 0]
                );
                if ($section->academic_year_id !== $year->id) {
                    $section->update(['academic_year_id' => $year->id]);
                }

                return $section;
            });
        })->unique('id')->values();
    }

    /** Tops every section up to 8 to 12 students. Some have Arabic names. Never removes anyone. */
    private function students(School $school, AcademicYear $year, $sections): void
    {
        foreach ($sections as $index => $section) {
            $current = SectionPlacement::onDate(Carbon::today()->toDateString())->where('section_id', $section->id)->count();
            $target = 8 + (($section->id + $index) % 5);
            $needed = max(0, $target - $current);

            for ($i = 0; $i < $needed; $i++) {
                $this->demoStudent($school, $year, $section, $current + $i);
            }
        }
    }

    private function demoStudent(School $school, AcademicYear $year, Section $section, int $seq): void
    {
        $seed = $section->id * 100 + $seq;
        $first = self::EN_FIRST[$seed % count(self::EN_FIRST)];
        $last = self::EN_LAST[intdiv($seed, 3) % count(self::EN_LAST)];
        $arabic = $seed % 2 === 0;

        $family = Family::create([
            'name' => "Demo family {$section->id}-{$seq}",
            'primary_phone' => '05'.str_pad((string) (10000000 + $seed), 8, '0', STR_PAD_LEFT),
            'is_demo' => true,
        ]);
        Guardian::create([
            'family_id' => $family->id, 'name' => "Demo guardian {$seq}", 'relationship' => 'Parent',
            'phone' => $family->primary_phone, 'is_primary' => true, 'can_view' => true, 'is_demo' => true,
        ]);

        $student = Student::create([
            'family_id' => $family->id,
            'student_no' => StudentNumbers::next($school),
            'first_name' => $first,
            'last_name' => $last,
            'first_name_ar' => $arabic ? self::AR_FIRST[$seed % count(self::AR_FIRST)] : null,
            'last_name_ar' => $arabic ? self::AR_LAST[intdiv($seed, 3) % count(self::AR_LAST)] : null,
            'date_of_birth' => Carbon::create($year->starts_on->year - 8 - ($section->grade_id % 4), 1 + ($seed % 12), 1 + ($seed % 27)),
            'gender' => $seed % 2 === 0 ? 'Male' : 'Female',
            'nationality' => 'Demo',
            'sis_status' => 'active',
            'is_demo' => true,
        ]);
        Students::linkGuardians($student);

        $start = $year->starts_on;
        $enrollment = Enrollment::create([
            'school_id' => $school->id, 'student_id' => $student->id, 'academic_year_id' => $year->id,
            'campus_id' => $section->campus_id, 'grade_id' => $section->grade_id, 'status' => 'active',
            'starts_on' => $start, 'source' => 'direct', 'is_demo' => true,
        ]);
        SectionPlacement::create([
            'school_id' => $school->id, 'enrollment_id' => $enrollment->id, 'student_id' => $student->id,
            'section_id' => $section->id, 'starts_on' => $start,
        ]);
    }

    /** Demo Teacher leads the first two sections, demo Homeroom teacher the next two. Skipped when the users are missing. */
    private function teachers(AcademicYear $year, $sections): void
    {
        $teacher = User::whereHas('roles', fn ($q) => $q->where('roles.school_id', $year->school_id)->where('roles.name', 'Teacher'))->orderBy('id')->first();
        $homeroom = User::whereHas('roles', fn ($q) => $q->where('roles.school_id', $year->school_id)->where('roles.name', 'Homeroom teacher'))->orderBy('id')->first();
        $picks = [[$teacher, $sections->get(0)], [$teacher, $sections->get(1)], [$homeroom, $sections->get(2)], [$homeroom, $sections->get(3)]];

        foreach ($picks as [$user, $section]) {
            if (! $user || ! $section || StaffAssignment::where('section_id', $section->id)->where('role', 'homeroom')->exists()) {
                continue;
            }
            SisSections::assignHomeroom($section, $user, $year->starts_on, $user);
        }
    }

    /** Submitted registers for the last five school days, with a realistic mix of codes. */
    private function registers(School $school, AcademicYear $year, $sections): void
    {
        $codes = AttendanceCodes::forSchool($school->id)->keyBy('code');
        $days = $this->schoolDays($school, 5);

        foreach ($sections as $section) {
            $homeroom = StaffAssignment::where('section_id', $section->id)->where('role', 'homeroom')->first();
            foreach ($days as $day) {
                if (AttendanceRegister::where('section_id', $section->id)->where('date', $day->toDateString())->where('session', 'day')->exists()) {
                    continue;
                }
                if ($day->lt($year->starts_on)) {
                    continue;
                }

                $register = AttendanceRegister::create([
                    'school_id' => $school->id, 'section_id' => $section->id, 'date' => $day->toDateString(), 'session' => 'day',
                    'taken_by' => $homeroom?->user_id, 'submitted_at' => $day->copy()->setTime(8, 15), 'status' => 'submitted', 'is_demo' => true,
                ]);

                $roster = SectionPlacement::with('student')->where('section_id', $section->id)->onDate($day->toDateString())->get();
                foreach ($roster as $placement) {
                    $pick = $this->code(crc32($placement->student_id.$day->toDateString()));
                    AttendanceMark::create([
                        'school_id' => $school->id, 'register_id' => $register->id, 'student_id' => $placement->student_id,
                        'code_id' => $codes[$pick['code']]->id, 'minutes' => $pick['minutes'], 'reason' => $pick['reason'],
                    ]);
                }
            }
        }
    }

    /** @return array{code: string, minutes: ?int, reason: ?string} */
    private function code(int $hash): array
    {
        $roll = abs($hash) % 100;

        return match (true) {
            $roll < 86 => ['code' => 'P', 'minutes' => null, 'reason' => null],
            $roll < 91 => ['code' => 'A', 'minutes' => null, 'reason' => $roll % 2 ? 'Sick' : 'Family'],
            $roll < 96 => ['code' => 'L', 'minutes' => [5, 10, 15][$roll % 3], 'reason' => null],
            $roll < 99 => ['code' => 'E', 'minutes' => null, 'reason' => 'Appointment'],
            default => ['code' => 'ED', 'minutes' => null, 'reason' => 'Transport'],
        };
    }

    /** The last $count school days before today. The UAE week is Mon to Fri, Saudi Arabia Sun to Thu. */
    private function schoolDays(School $school, int $count): array
    {
        $saudi = $school->country === 'SA';
        $days = [];
        $day = Carbon::yesterday();
        while (count($days) < $count) {
            $weekend = $saudi ? [Carbon::FRIDAY, Carbon::SATURDAY] : [Carbon::SATURDAY, Carbon::SUNDAY];
            if (! in_array($day->dayOfWeek, $weekend, true)) {
                $days[] = $day->copy()->startOfDay();
            }
            $day = $day->subDay();
        }

        return array_reverse($days);
    }
}
