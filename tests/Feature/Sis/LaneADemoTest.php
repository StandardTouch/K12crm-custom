<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';
require_once __DIR__.'/../../Support/SisLaneATimetableHelpers.php';

use App\Models\Sis\ClassGroup;
use App\Models\Sis\Enrollment;
use App\Models\Sis\ExamEntry;
use App\Models\Sis\ExamSession;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\Subject;
use App\Models\Sis\TimetableVersion;
use App\Services\Sis\SisDemo;
use App\Services\Sis\Timetable;

/** Phase 5 (SIS) lane A demo parts: TimetableDemo (30) and ExamsDemo (31). Loaded twice, nothing duplicates. */

it('loads the timetable and exam demo once, with a clash free published timetable', function () {
    $school = s1School('la-demo', true);
    $school->forceFill(['is_demo' => true])->save();
    $year = inSchool($school, fn () => AcademicYear::create([
        'school_id' => $school->id, 'campus_id' => null, 'name' => '2026-2027',
        'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30', 'status' => 'active', 'is_demo' => true,
    ]));

    staffIn($school, 'Teacher', 'demo-teacher-a@x.test');
    staffIn($school, 'Homeroom teacher', 'demo-teacher-b@x.test');

    // Two sections with a few students each, so the demo has real rosters to build class groups from.
    inSchool($school, function () use ($school, $year) {
        $campus = \App\Models\Campus::first();
        $grade = \App\Models\Grade::first();
        foreach (['A', 'B'] as $name) {
            $section = \App\Models\Section::create([
                'school_id' => $school->id, 'campus_id' => $campus->id, 'grade_id' => $grade->id,
                'academic_year' => 2026, 'academic_year_id' => $year->id, 'name' => $name, 'max_seats' => 24, 'enrolled' => 0,
            ]);
            foreach (range(1, 3) as $n) {
                $family = s1Family($school, "Demo {$name}{$n}", '05'.random_int(10000000, 99999999))[0];
                $student = s1Child($school, $family, "Kid{$name}{$n}", 'Demo');
                $student->forceFill(['is_demo' => true])->save();
                $enrollment = Enrollment::create([
                    'student_id' => $student->id, 'academic_year_id' => $year->id, 'campus_id' => $campus->id,
                    'grade_id' => $grade->id, 'status' => 'active', 'starts_on' => $year->starts_on, 'source' => 'direct',
                ]);
                SectionPlacement::create(['school_id' => $school->id, 'enrollment_id' => $enrollment->id, 'student_id' => $student->id,
                    'section_id' => $section->id, 'starts_on' => $year->starts_on]);
            }
        }
    });

    SisDemo::load($school);
    SisDemo::load($school);

    inSchool($school, function () {
        expect(Subject::where('is_demo', true)->count())->toBe(4)
            ->and(ClassGroup::count())->toBeGreaterThan(0)
            ->and(TimetableVersion::where('is_demo', true)->count())->toBe(1);

        $version = TimetableVersion::where('is_demo', true)->first();
        expect($version->status)->toBe('published')
            ->and($version->slots()->count())->toBeGreaterThan(0)
            ->and(Timetable::clashes($version))->toBe([]);

        expect(ExamSession::where('is_demo', true)->count())->toBe(1)
            ->and(ExamEntry::count())->toBeGreaterThan(0);
    });
});
