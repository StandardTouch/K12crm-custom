<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';
require_once __DIR__.'/../../Support/SisLaneATimetableHelpers.php';

use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\Room;
use App\Models\Sis\TimetableSlot;
use App\Services\Sis\Timetable;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

/** Phase 5 (SIS-22): multiple rooms per lesson, elective conflicts, cover screens, workload limit. */

it('clashes a second lesson that uses a room only as an extra room', function () {
    $w = ttWorld('tt-multi');
    $v = ttDraft($w);
    $p1 = ttPeriod($w['school'], 'P1');
    ttSlot($w, $v, ['day' => 3, 'period_id' => $p1->id, 'class_group_id' => $w['maths']->id, 'room_id' => $w['r1']->id, 'extra_room_ids' => [$w['r2']->id], 'user_id' => $w['teacherA']->id]);
    ttSlot($w, $v, ['day' => 3, 'period_id' => $p1->id, 'class_group_id' => $w['science']->id, 'room_id' => $w['r2']->id, 'user_id' => $w['teacherB']->id]);

    $types = inSchool($w['school'], fn () => collect(Timetable::clashes($v))->pluck('type')->all());
    expect($types)->toBe(['room']);
});

it('keeps two electives in different periods clash free, and reports the one that shares a student', function () {
    $w = ttWorld('tt-elective');
    $v = ttDraft($w);
    $p1 = ttPeriod($w['school'], 'P1');
    $p2 = ttPeriod($w['school'], 'P2');
    $student = inSchool($w['school'], function () use ($w) {
        $family = s1Family($w['school'], 'Elective family', '0509988776')[0];

        return s1Child($w['school'], $family, 'Elect', 'Ive');
    });
    inSchool($w['school'], function () use ($student, $w) {
        ClassGroupMember::create(['school_id' => $w['school']->id, 'class_group_id' => $w['maths']->id, 'student_id' => $student->id, 'starts_on' => '2026-09-01']);
        ClassGroupMember::create(['school_id' => $w['school']->id, 'class_group_id' => $w['science']->id, 'student_id' => $student->id, 'starts_on' => '2026-09-01']);
    });

    ttSlot($w, $v, ['day' => 4, 'period_id' => $p1->id, 'class_group_id' => $w['maths']->id, 'room_id' => $w['r1']->id, 'user_id' => $w['teacherA']->id]);
    ttSlot($w, $v, ['day' => 4, 'period_id' => $p2->id, 'class_group_id' => $w['science']->id, 'room_id' => $w['r2']->id, 'user_id' => $w['teacherB']->id]);

    inSchool($w['school'], function () use ($v) {
        expect(Timetable::clashes($v))->toBe([])
            ->and(Timetable::studentConflicts($v))->toBe([]);
    });

    ttSlot($w, $v, ['day' => 4, 'period_id' => $p1->id, 'class_group_id' => $w['science']->id, 'room_id' => $w['r2']->id, 'user_id' => $w['teacherB']->id]);
    inSchool($w['school'], function () use ($v) {
        $conflicts = Timetable::studentConflicts($v);
        expect($conflicts)->toHaveCount(1)->and($conflicts[0]['type'])->toBe('student');
    });
});

it('flags a class group that has more students than the room seats', function () {
    $w = ttWorld('tt-capacity');
    $v = ttDraft($w);
    $p1 = ttPeriod($w['school'], 'P1');
    inSchool($w['school'], function () use ($w) {
        $w['r2']->update(['capacity' => 1]);
        $family = s1Family($w['school'], 'Crowd', '0501112233');
        foreach (['One', 'Two'] as $name) {
            $child = s1Child($w['school'], $family[0], $name, 'Crowd');
            ClassGroupMember::create(['school_id' => $w['school']->id, 'class_group_id' => $w['maths']->id, 'student_id' => $child->id, 'starts_on' => '2026-09-01']);
        }
    });
    ttSlot($w, $v, ['day' => 5, 'period_id' => $p1->id, 'class_group_id' => $w['maths']->id, 'room_id' => $w['r2']->id, 'user_id' => $w['teacherA']->id]);

    $types = inSchool($w['school'], fn () => collect(Timetable::clashes($v))->pluck('type')->all());
    expect($types)->toBe(['capacity']);
});

it('serves the cover screen, records a cover over HTTP, and refuses one for a teacher', function () {
    $w = ttWorld('tt-cover-http');
    $v = ttDraft($w);
    $p1 = ttPeriod($w['school'], 'P1');
    $slot = ttSlot($w, $v, ['day' => 1, 'period_id' => $p1->id, 'class_group_id' => $w['maths']->id, 'room_id' => $w['r1']->id, 'user_id' => $w['teacherA']->id]);
    inSchool($w['school'], function () use ($v, $w) {
        Timetable::approve($v, $w['registrar']);
        Timetable::publish($v, Carbon::parse('2026-09-01'), $w['registrar']);
    });

    $this->actingAs($w['registrar'])->withSession(['school_id' => $w['school']->id])
        ->get('/sis/timetable/tools?tab=cover&a='.$v->id.'&date=2026-12-21&slot='.$slot->id)->assertOk();

    $this->actingAs($w['registrar'])->withSession(['school_id' => $w['school']->id])
        ->post('/sis/timetable/cover', ['slot_id' => $slot->id, 'date' => '2026-12-21', 'cover_user_id' => $w['teacherB']->id, 'reason' => 'Course'])
        ->assertRedirect();
    expect(inSchool($w['school'], fn () => \App\Models\Sis\CoverAssignment::where('slot_id', $slot->id)->count()))->toBe(1);

    $this->actingAs($w['teacherA'])->withSession(['school_id' => $w['school']->id])
        ->post('/sis/timetable/cover', ['slot_id' => $slot->id, 'date' => '2026-12-21', 'cover_user_id' => $w['teacherB']->id])
        ->assertForbidden();
});

it('shows the workload limit from the school setting, and flags a teacher over it', function () {
    $w = ttWorld('tt-limit');
    $w['school']->forceFill(['settings' => array_merge($w['school']->settings ?? [], ['sis' => ['timetable' => ['max_periods_per_week' => 1]]])])->save();
    $v = ttDraft($w);
    ttSlot($w, $v, ['day' => 1, 'period_id' => ttPeriod($w['school'], 'P1')->id, 'class_group_id' => $w['maths']->id, 'room_id' => $w['r1']->id, 'user_id' => $w['teacherA']->id]);
    ttSlot($w, $v, ['day' => 2, 'period_id' => ttPeriod($w['school'], 'P2')->id, 'class_group_id' => $w['maths']->id, 'room_id' => $w['r1']->id, 'user_id' => $w['teacherA']->id]);

    inSchool($w['school'], function () use ($v) {
        Tenant::set(\App\Models\School::find(Tenant::id()));
        $load = Timetable::workload($v);
        expect($load[0]['limit'])->toBe(1)->and($load[0]['over'])->toBeTrue();
    });
});
