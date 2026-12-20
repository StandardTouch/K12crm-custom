<?php

// Phase 5 (SIS) lane A timetable fixtures. Shared by TimetableTest and TimetableAdvancedTest.

use App\Models\Campus;
use App\Models\Grade;
use App\Models\School;
use App\Models\Sis\Period;
use App\Models\Sis\Room;
use App\Models\Sis\TimetableSlot;
use App\Models\Sis\TimetableVersion;
use App\Services\Sis\SchoolCalendar;
use App\Services\Sis\Structure;
use App\Services\Sis\Timetable;

/** A bell schedule with four lessons and a break, for the campus (default schedule). */
function ttSchedule(School $school): void
{
    inSchool($school, fn () => SchoolCalendar::saveSchedule([
        'name_en' => 'Standard', 'name_ar' => null, 'kind' => 'normal', 'campus_id' => null, 'is_default' => true,
        'effective_from' => null, 'effective_to' => null,
        'periods' => [
            ['name' => 'P1', 'name_ar' => null, 'starts_at' => '07:30', 'ends_at' => '08:25', 'is_break' => false],
            ['name' => 'P2', 'name_ar' => null, 'starts_at' => '08:25', 'ends_at' => '09:20', 'is_break' => false],
            ['name' => 'Break', 'name_ar' => null, 'starts_at' => '09:20', 'ends_at' => '09:35', 'is_break' => true],
            ['name' => 'P3', 'name_ar' => null, 'starts_at' => '09:35', 'ends_at' => '10:30', 'is_break' => false],
        ],
    ]));
}

/** Everything a timetable test needs: a year, a schedule, two class groups, rooms and three staff. */
function ttWorld(string $slug): array
{
    $school = s1School($slug, true);
    $year = s1Year($school);
    ttSchedule($school);
    $campus = inSchool($school, fn () => Campus::first());

    $groups = inSchool($school, function () use ($school, $year, $campus) {
        $grade = Grade::first();
        $maths = Structure::saveSubject(['code' => 'MATH', 'name_en' => 'Maths', 'name_ar' => 'رياضيات', 'is_core' => true]);
        $science = Structure::saveSubject(['code' => 'SCI', 'name_en' => 'Science', 'is_core' => true]);
        $courseM = Structure::saveCourse(['subject_id' => $maths->id, 'grade_id' => $grade->id, 'is_mandatory' => true]);
        $courseS = Structure::saveCourse(['subject_id' => $science->id, 'grade_id' => $grade->id, 'is_mandatory' => true]);

        return [
            'maths' => Structure::saveClassGroup(['course_id' => $courseM->id, 'academic_year_id' => $year->id, 'campus_id' => $campus->id, 'name' => 'Maths 5A', 'code' => 'M5A']),
            'science' => Structure::saveClassGroup(['course_id' => $courseS->id, 'academic_year_id' => $year->id, 'campus_id' => $campus->id, 'name' => 'Science 5A', 'code' => 'S5A']),
        ];
    });

    $rooms = inSchool($school, fn () => [
        'r1' => Room::create(['campus_id' => $campus->id, 'name' => 'R1', 'capacity' => 30]),
        'r2' => Room::create(['campus_id' => $campus->id, 'name' => 'R2', 'capacity' => 30]),
    ]);

    return [
        'school' => $school, 'year' => $year, 'campus' => $campus,
        'maths' => $groups['maths'], 'science' => $groups['science'],
        'r1' => $rooms['r1'], 'r2' => $rooms['r2'],
        'teacherA' => staffIn($school, 'Teacher', 'tt-a-'.$slug.'@x.test'),
        'teacherB' => staffIn($school, 'Teacher', 'tt-b-'.$slug.'@x.test'),
        'homeroom' => staffIn($school, 'Homeroom teacher', 'tt-h-'.$slug.'@x.test'),
        'registrar' => staffIn($school, 'Registrar', 'tt-r-'.$slug.'@x.test'),
    ];
}

function ttPeriod(School $school, string $name): Period
{
    return inSchool($school, fn () => Period::where('name', $name)->where('is_break', false)->firstOrFail());
}

/** A draft version for the campus, with the 2026-27 year. */
function ttDraft(array $w, string $name = 'Term 1', int $cycle = 5, ?string $cycleStart = null): TimetableVersion
{
    return inSchool($w['school'], fn () => Timetable::createVersion([
        'academic_year_id' => $w['year']->id, 'campus_id' => $w['campus']->id, 'name' => $name,
        'cycle_days' => $cycle, 'cycle_starts_on' => $cycleStart,
    ]));
}

function ttSlot(array $w, TimetableVersion $v, array $data): TimetableSlot
{
    return inSchool($w['school'], fn () => Timetable::saveSlot($v, array_merge([
        'extra_room_ids' => [], 'is_double' => false,
    ], $data)));
}
