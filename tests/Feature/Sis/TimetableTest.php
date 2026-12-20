<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\CalendarDay;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\School;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\CalendarDay as SisCalendarDay;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\Period;
use App\Models\Sis\Room;
use App\Models\Sis\TimetableSlot;
use App\Models\Sis\TimetableVersion;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\SchoolCalendar;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\Slots\HomeWidgets\TodayTimetableWidget;
use App\Services\Sis\Slots\Slots;
use App\Services\Sis\Structure;
use App\Services\Sis\Timetable;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

/** Phase 5 (SIS) lane A: timetable versions, clash checks, publishing, cover, CSV import and the screens. */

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

it('flags a teacher and room clash, blocks approval until fixed, then approves', function () {
    $w = ttWorld('tt-clash');
    $v = ttDraft($w);
    $p1 = ttPeriod($w['school'], 'P1');

    ttSlot($w, $v, ['day' => 1, 'period_id' => $p1->id, 'class_group_id' => $w['maths']->id, 'room_id' => $w['r1']->id, 'user_id' => $w['teacherA']->id]);
    $clash = ttSlot($w, $v, ['day' => 1, 'period_id' => $p1->id, 'class_group_id' => $w['science']->id, 'room_id' => $w['r1']->id, 'user_id' => $w['teacherA']->id]);

    $types = inSchool($w['school'], fn () => collect(Timetable::clashes($v))->pluck('type')->sort()->values()->all());
    expect($types)->toBe(['room', 'teacher']);

    inSchool($w['school'], function () use ($v, $clash, $w) {
        expect(fn () => Timetable::approve($v, $w['registrar']))->toThrow(SisRuleException::class);
        expect($v->fresh()->status)->toBe('draft');

        Timetable::saveSlot($v, ['day' => 1, 'period_id' => $clash->period_id, 'class_group_id' => $w['science']->id, 'room_id' => $w['r2']->id, 'user_id' => $w['teacherB']->id], $clash);
        expect(Timetable::clashes($v))->toBe([]);

        expect(Timetable::approve($v, $w['registrar'])->status)->toBe('approved');
    });
});

it('reports a student clash when two class groups share a student in the same period', function () {
    $w = ttWorld('tt-student');
    $v = ttDraft($w);
    $p2 = ttPeriod($w['school'], 'P2');
    $student = inSchool($w['school'], function () use ($w) {
        $family = s1Family($w['school'], 'Clash family', '0501234567')[0];

        return s1Child($w['school'], $family, 'Shared', 'Student');
    });
    inSchool($w['school'], function () use ($student, $w) {
        ClassGroupMember::create(['school_id' => $w['school']->id, 'class_group_id' => $w['maths']->id, 'student_id' => $student->id, 'starts_on' => '2026-09-01']);
        ClassGroupMember::create(['school_id' => $w['school']->id, 'class_group_id' => $w['science']->id, 'student_id' => $student->id, 'starts_on' => '2026-09-01']);
    });

    ttSlot($w, $v, ['day' => 2, 'period_id' => $p2->id, 'class_group_id' => $w['maths']->id, 'room_id' => $w['r1']->id, 'user_id' => $w['teacherA']->id]);
    ttSlot($w, $v, ['day' => 2, 'period_id' => $p2->id, 'class_group_id' => $w['science']->id, 'room_id' => $w['r2']->id, 'user_id' => $w['teacherB']->id]);

    $conflicts = inSchool($w['school'], fn () => Timetable::studentConflicts($v));
    expect($conflicts)->toHaveCount(1)
        ->and($conflicts[0]['count'])->toBe(1)
        ->and($conflicts[0]['message'])->toContain('1');
});

it('publishes from a date, closes the previous version, and refuses an overlapping one', function () {
    $w = ttWorld('tt-publish');
    $first = ttDraft($w, 'Term 1');
    $p1 = ttPeriod($w['school'], 'P1');
    ttSlot($w, $first, ['day' => 1, 'period_id' => $p1->id, 'class_group_id' => $w['maths']->id, 'room_id' => $w['r1']->id, 'user_id' => $w['teacherA']->id]);

    inSchool($w['school'], function () use ($first, $w) {
        Timetable::approve($first, $w['registrar']);
        Timetable::publish($first, Carbon::parse('2026-09-01'), $w['registrar']);
        expect($first->fresh()->effective_from->toDateString())->toBe('2026-09-01');

        // Read only once published.
        expect(fn () => Timetable::saveSlot($first->fresh(), ['day' => 2, 'period_id' => ttPeriod($w['school'], 'P2')->id, 'class_group_id' => $w['maths']->id]))
            ->toThrow(SisRuleException::class);

        $second = Timetable::copyVersion($first->fresh(), 'Term 2', $w['registrar']);
        Timetable::approve($second, $w['registrar']);
        Timetable::publish($second, Carbon::parse('2026-11-16'), $w['registrar']);

        expect($first->fresh()->effective_to->toDateString())->toBe('2026-11-15')
            ->and(TimetableVersion::where('status', 'published')->count())->toBe(2);

        // A third version from before the second one's start would overlap it.
        $third = Timetable::copyVersion($second->fresh(), 'Late', $w['registrar']);
        Timetable::approve($third, $w['registrar']);
        expect(fn () => Timetable::publish($third, Carbon::parse('2026-11-01'), $w['registrar']))->toThrow(SisRuleException::class);
    });
});

it('answers forStudent and forTeacher for the right cycle day, and skips the closed day', function () {
    $w = ttWorld('tt-reads');
    $v = ttDraft($w);
    $p1 = ttPeriod($w['school'], 'P1');
    $student = inSchool($w['school'], function () use ($w) {
        $family = s1Family($w['school'], 'Reads family', '0507654321')[0];
        $child = s1Child($w['school'], $family, 'Reader', 'Child');
        ClassGroupMember::create(['school_id' => $w['school']->id, 'class_group_id' => $w['maths']->id, 'student_id' => $child->id, 'starts_on' => '2026-09-01']);

        return $child;
    });
    // Day 1 is Monday in the UAE week; 21 Dec 2026 is a Monday.
    ttSlot($w, $v, ['day' => 1, 'period_id' => $p1->id, 'class_group_id' => $w['maths']->id, 'room_id' => $w['r1']->id, 'user_id' => $w['teacherA']->id]);

    inSchool($w['school'], function () use ($v, $w, $student) {
        Timetable::approve($v, $w['registrar']);
        Timetable::publish($v, Carbon::parse('2026-09-01'), $w['registrar']);

        $monday = Timetable::forStudent($student, '2026-12-21');
        expect($monday)->toHaveCount(1)
            ->and($monday[0]['class_group'])->toBe('Maths 5A')
            ->and($monday[0]['starts_at'])->toBe('07:30')
            ->and(Timetable::forStudent($student, '2026-12-22'))->toBe([]);

        $teaching = Timetable::periodsForTeacher($w['teacherA'], '2026-12-21');
        expect($teaching)->toHaveCount(1)
            ->and($teaching[0])->toHaveKeys(['class_group_id', 'period_id', 'starts_at', 'ends_at', 'room'])
            ->and($teaching[0]['room'])->toBe('R1');
        expect(Timetable::forTeacher($w['teacherB'], '2026-12-21'))->toBe([]);
    });
});

it('uses the school calendar for rotating cycles, so holidays do not take a cycle day', function () {
    $w = ttWorld('tt-rotate');
    $v = ttDraft($w, 'Rotation', 6, '2026-12-21');
    inSchool($w['school'], function () use ($w, $v) {
        SisCalendarDay::create([
            'school_id' => $w['school']->id, 'academic_year_id' => $w['year']->id, 'campus_id' => null,
            'date' => '2026-12-22', 'type' => 'holiday', 'name_en' => 'Test holiday',
        ]);
        $v->refresh();
        expect(Timetable::cycleDay(Carbon::parse('2026-12-21'), $v))->toBe(1)
            ->and(Timetable::cycleDay(Carbon::parse('2026-12-22'), $v))->toBeNull()
            ->and(Timetable::cycleDay(Carbon::parse('2026-12-23'), $v))->toBe(2)
            ->and(Timetable::cycleDay(Carbon::parse('2026-12-24'), $v))->toBe(3)
            ->and(Timetable::cycleDay(Carbon::parse('2026-12-27'), $v))->toBeNull()
            ->and(Timetable::cycleDay(Carbon::parse('2026-12-28'), $v))->toBe(5)
            ->and(Timetable::cycleDay(Carbon::parse('2026-12-29'), $v))->toBe(6)
            ->and(Timetable::cycleDay(Carbon::parse('2026-12-30'), $v))->toBe(1);
    });
});

it('moves a lesson to the cover teacher for one day, and the finder skips busy staff', function () {
    $w = ttWorld('tt-cover');
    $v = ttDraft($w);
    $p1 = ttPeriod($w['school'], 'P1');
    $slot = ttSlot($w, $v, ['day' => 1, 'period_id' => $p1->id, 'class_group_id' => $w['maths']->id, 'room_id' => $w['r1']->id, 'user_id' => $w['teacherA']->id]);

    inSchool($w['school'], function () use ($v, $w, $slot) {
        Timetable::approve($v, $w['registrar']);
        Timetable::publish($v, Carbon::parse('2026-09-01'), $w['registrar']);

        $free = Timetable::freeTeachers($v, 1, $slot->period_id, Carbon::parse('2026-12-21'))->pluck('id')->all();
        expect($free)->toContain($w['teacherB']->id, $w['homeroom']->id)->not->toContain($w['teacherA']->id);

        Timetable::cover($slot, Carbon::parse('2026-12-21'), $w['teacherB']->id, 'Sick', $w['registrar']);

        expect(collect(Timetable::forTeacher($w['teacherA'], '2026-12-21')))->toHaveCount(0)
            ->and(Timetable::forTeacher($w['teacherB'], '2026-12-21')[0]['cover'])->toBeTrue()
            ->and(Timetable::forTeacher($w['teacherA'], '2026-12-28'))->toHaveCount(1);
        expect(Timetable::freeTeachers($v, 1, $slot->period_id, Carbon::parse('2026-12-21'))->pluck('id')->all())
            ->not->toContain($w['teacherB']->id);

        expect(fn () => Timetable::cover($slot, Carbon::parse('2026-12-22'), $w['teacherB']->id, null, $w['registrar']))
            ->toThrow(SisRuleException::class);
    });
});

it('reads a CSV with names and codes, reports bad rows, and saves only the good ones', function () {
    $w = ttWorld('tt-csv');
    $v = ttDraft($w);
    $csv = implode("\n", [
        'day,period,class_group,room,teacher_email',
        '1,P1,M5A,R1,'.$w['teacherA']->email,
        '2,P1,Science 5A,R2,'.$w['teacherB']->email,
        '3,P9,M5A,,',
        '4,P2,UNKNOWN,,',
        '5,P2,S5A,R7,',
        '5,P2,S5A,,',
    ]);

    inSchool($w['school'], function () use ($v, $csv, $w) {
        $result = Timetable::parseCsv($csv, $v);
        $rows = $result['rows'];
        expect($rows)->toHaveCount(6)
            ->and($rows[0]['error'])->toBeNull()
            ->and($rows[0]['class_group_id'])->toBe($w['maths']->id)
            ->and($rows[1]['error'])->toBeNull()
            ->and($rows[2]['error'])->toContain('Period')
            ->and($rows[3]['error'])->not->toBeNull()
            ->and($rows[4]['error'])->not->toBeNull()
            ->and($rows[5]['error'])->toBeNull();

        $valid = array_values(array_filter($rows, fn ($r) => $r['error'] === null));
        $created = Timetable::importRows($v, array_map(fn ($r) => [
            'day' => $r['day'], 'period_id' => $r['period_id'], 'class_group_id' => $r['class_group_id'],
            'room_id' => $r['room_id'], 'user_id' => $r['user_id'],
        ], $valid), $w['registrar']);

        expect($created)->toBe(3)->and($v->slots()->count())->toBe(3);
    });
});

it('compares two versions and reports teacher workload against the limit', function () {
    $w = ttWorld('tt-compare');
    $a = ttDraft($w, 'A');
    $b = ttDraft($w, 'B');
    $p1 = ttPeriod($w['school'], 'P1');
    $p2 = ttPeriod($w['school'], 'P2');
    ttSlot($w, $a, ['day' => 1, 'period_id' => $p1->id, 'class_group_id' => $w['maths']->id, 'room_id' => $w['r1']->id, 'user_id' => $w['teacherA']->id]);
    ttSlot($w, $a, ['day' => 2, 'period_id' => $p2->id, 'class_group_id' => $w['maths']->id, 'room_id' => $w['r1']->id, 'user_id' => $w['teacherA']->id]);
    ttSlot($w, $b, ['day' => 1, 'period_id' => $p1->id, 'class_group_id' => $w['maths']->id, 'room_id' => $w['r1']->id, 'user_id' => $w['teacherA']->id]);

    inSchool($w['school'], function () use ($a, $b, $w) {
        $diff = Timetable::compare($a, $b);
        expect($diff['same'])->toBe(1)
            ->and($diff['only_a'])->toHaveCount(1)
            ->and($diff['only_a'][0]['day'])->toBe(2)
            ->and($diff['only_b'])->toHaveCount(0);

        $load = Timetable::workload($a);
        expect($load[0]['user_id'])->toBe($w['teacherA']->id)
            ->and($load[0]['periods'])->toBe(2)
            ->and($load[0]['over'])->toBeFalse();
    });
});

it('serves the grid to a registrar, refuses a teacher from editing, and 404s when SIS is off', function () {
    $w = ttWorld('tt-http');
    $v = ttDraft($w);
    $p1 = ttPeriod($w['school'], 'P1');
    ttSlot($w, $v, ['day' => 1, 'period_id' => $p1->id, 'class_group_id' => $w['maths']->id, 'room_id' => $w['r1']->id, 'user_id' => $w['teacherA']->id]);

    $this->actingAs($w['registrar'])->withSession(['school_id' => $w['school']->id])
        ->get('/sis/timetable?version='.$v->id.'&view=class&subject='.$w['maths']->id)->assertOk();
    $this->actingAs($w['registrar'])->withSession(['school_id' => $w['school']->id])
        ->get('/sis/timetable/tools?tab=workload&a='.$v->id)->assertOk();
    $this->actingAs($w['teacherA'])->withSession(['school_id' => $w['school']->id])
        ->get('/sis/timetable')->assertOk();
    $this->actingAs($w['teacherA'])->withSession(['school_id' => $w['school']->id])
        ->post('/sis/timetable/versions/'.$v->id.'/cells', ['day' => 2, 'period_id' => $p1->id, 'class_group_id' => $w['maths']->id])
        ->assertForbidden();

    $off = s1School('tt-http-off', false);
    $this->actingAs(staffIn($off, 'Registrar'))->withSession(['school_id' => $off->id])
        ->get('/sis/timetable')->assertNotFound();
});

it('shows a teacher their lessons today on the SIS home, and nobody else', function () {
    $w = ttWorld('tt-widget');
    $v = ttDraft($w);
    $p1 = ttPeriod($w['school'], 'P1');
    ttSlot($w, $v, ['day' => 1, 'period_id' => $p1->id, 'class_group_id' => $w['maths']->id, 'room_id' => $w['r1']->id, 'user_id' => $w['teacherA']->id]);

    inSchool($w['school'], function () use ($v, $w) {
        Timetable::approve($v, $w['registrar']);
        Timetable::publish($v, Carbon::today()->subDay(), $w['registrar']);

        $widgets = collect(Slots::for(Slots::HOME_WIDGETS, $w['teacherA']))->map(fn ($s) => $s::class)->all();
        expect($widgets)->toContain(TodayTimetableWidget::class);
        expect(collect(Slots::for(Slots::HOME_WIDGETS, $w['registrar']))->map(fn ($s) => $s::class)->all())
            ->not->toContain(TodayTimetableWidget::class);
    });
});
