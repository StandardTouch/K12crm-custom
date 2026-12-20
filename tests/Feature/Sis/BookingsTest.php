<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';
require_once __DIR__.'/../../Support/SisLaneATimetableHelpers.php';

use App\Models\Sis\BookableResource;
use App\Models\Sis\Booking;
use App\Services\Sis\Bookings;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\Timetable;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Phase 5 (SIS-40): bookable rooms and equipment, clashes with bookings and with timetable lessons. */

function bkResource(array $w, array $overrides = []): BookableResource
{
    return inSchool($w['school'], fn () => Bookings::saveResource(array_merge([
        'campus_id' => $w['campus']->id, 'room_id' => $w['r1']->id, 'name' => 'Hall', 'kind' => 'room', 'capacity' => 40,
    ], $overrides)));
}

it('refuses a booking that overlaps another one on the same resource, and allows a free time', function () {
    $w = ttWorld('bk-overlap');
    $hall = bkResource($w, ['room_id' => null, 'name' => 'Hall']);

    inSchool($w['school'], function () use ($w, $hall) {
        $day = Carbon::parse('2026-12-21');
        Bookings::book($hall, $w['teacherA'], $day, ['starts_at' => '10:00', 'ends_at' => '11:00'], 'Assembly');

        expect(fn () => Bookings::book($hall, $w['teacherB'], $day, ['starts_at' => '10:30', 'ends_at' => '11:30'], 'Club'))
            ->toThrow(ValidationException::class);
        expect(Bookings::book($hall, $w['teacherB'], $day, ['starts_at' => '11:00', 'ends_at' => '12:00'], 'Club'))->toBeInstanceOf(Booking::class);
        expect(Bookings::book($hall, $w['teacherB'], Carbon::parse('2026-12-22'), ['starts_at' => '10:00', 'ends_at' => '11:00']))->toBeInstanceOf(Booking::class);

        expect(fn () => Bookings::book($hall, $w['teacherA'], $day, ['starts_at' => '12:00', 'ends_at' => '11:00']))
            ->toThrow(ValidationException::class);
    });
});

it('frees a cancelled booking, and keeps the row', function () {
    $w = ttWorld('bk-cancel');
    $hall = bkResource($w, ['room_id' => null]);

    inSchool($w['school'], function () use ($w, $hall) {
        $day = Carbon::parse('2026-12-21');
        $first = Bookings::book($hall, $w['teacherA'], $day, ['starts_at' => '10:00', 'ends_at' => '11:00']);
        Bookings::cancel($first, $w['teacherA']);

        expect(Booking::count())->toBe(1)
            ->and(Bookings::book($hall, $w['teacherB'], $day, ['starts_at' => '10:00', 'ends_at' => '11:00']))->toBeInstanceOf(Booking::class);
        expect(Bookings::day($hall, $day))->toHaveCount(1);
    });
});

it('clashes a booking of a linked room with a published lesson in that room on that day and period', function () {
    $w = ttWorld('bk-lesson');
    $v = ttDraft($w);
    $p1 = ttPeriod($w['school'], 'P1');
    ttSlot($w, $v, ['day' => 1, 'period_id' => $p1->id, 'class_group_id' => $w['maths']->id, 'room_id' => $w['r1']->id, 'user_id' => $w['teacherA']->id]);
    inSchool($w['school'], function () use ($v, $w) {
        Timetable::approve($v, $w['registrar']);
        Timetable::publish($v, Carbon::parse('2026-09-01'), $w['registrar']);
    });
    $linked = bkResource($w, ['room_id' => $w['r1']->id, 'name' => 'Room 1 (linked)']);
    $free = bkResource($w, ['room_id' => $w['r2']->id, 'name' => 'Room 2']);

    inSchool($w['school'], function () use ($w, $linked, $free, $p1) {
        // Monday 21 Dec 2026 is cycle day 1, and P1 is 07:30 to 08:25.
        expect(fn () => Bookings::book($linked, $w['teacherB'], Carbon::parse('2026-12-21'), ['period_id' => $p1->id]))
            ->toThrow(ValidationException::class);
        expect(fn () => Bookings::book($linked, $w['teacherB'], Carbon::parse('2026-12-21'), ['starts_at' => '08:00', 'ends_at' => '08:10']))
            ->toThrow(ValidationException::class);

        // Another day, the same room is free. So is the same period in another room.
        expect(Bookings::book($linked, $w['teacherB'], Carbon::parse('2026-12-22'), ['period_id' => $p1->id]))->toBeInstanceOf(Booking::class);
        expect(Bookings::book($free, $w['teacherB'], Carbon::parse('2026-12-21'), ['period_id' => $p1->id]))->toBeInstanceOf(Booking::class);
    });
});

it('refuses a break as a booking period and a switched off resource', function () {
    $w = ttWorld('bk-guards');
    $hall = bkResource($w, ['room_id' => null]);
    $breakPeriod = inSchool($w['school'], fn () => \App\Models\Sis\Period::where('is_break', true)->first());
    $off = inSchool($w['school'], fn () => Bookings::saveResource(['campus_id' => $w['campus']->id, 'name' => 'Old projector', 'kind' => 'equipment', 'is_active' => false]));

    inSchool($w['school'], function () use ($w, $hall, $breakPeriod, $off) {
        expect(fn () => Bookings::book($hall, $w['teacherA'], Carbon::parse('2026-12-21'), ['period_id' => $breakPeriod->id]))->toThrow(ValidationException::class);
        expect(fn () => Bookings::book($off, $w['teacherA'], Carbon::parse('2026-12-21'), ['starts_at' => '10:00', 'ends_at' => '11:00']))->toThrow(ValidationException::class);
    });
});

it('serves the week view to a teacher who can book, and only lets setup staff add resources', function () {
    $w = ttWorld('bk-http');
    $hall = bkResource($w, ['room_id' => null]);

    $this->actingAs($w['teacherA'])->withSession(['school_id' => $w['school']->id])
        ->get('/sis/bookings?week=2026-12-21&resource='.$hall->id)->assertOk();
    $this->actingAs($w['teacherA'])->withSession(['school_id' => $w['school']->id])
        ->post('/sis/bookings', ['resource_id' => $hall->id, 'date' => '2026-12-21', 'starts_at' => '13:00', 'ends_at' => '14:00', 'purpose' => 'Choir'])
        ->assertRedirect();
    $booking = inSchool($w['school'], fn () => Booking::where('purpose', 'Choir')->first());
    expect($booking)->not->toBeNull();

    $this->actingAs($w['teacherA'])->withSession(['school_id' => $w['school']->id])
        ->delete('/sis/bookings/'.$booking->id)->assertRedirect();
    expect(inSchool($w['school'], fn () => Booking::find($booking->id)->status))->toBe('cancelled');

    $this->actingAs($w['teacherA'])->withSession(['school_id' => $w['school']->id])
        ->post('/sis/bookings/resources', ['campus_id' => $w['campus']->id, 'name' => 'Sneaky', 'kind' => 'room'])
        ->assertForbidden();
    $this->actingAs($w['registrar'])->withSession(['school_id' => $w['school']->id])
        ->post('/sis/bookings/resources', ['campus_id' => $w['campus']->id, 'name' => 'Projector', 'kind' => 'equipment', 'capacity' => 1])
        ->assertRedirect();
    expect(inSchool($w['school'], fn () => BookableResource::where('name', 'Projector')->exists()))->toBeTrue();

    $off = s1School('bk-http-off', false);
    $this->actingAs(staffIn($off, 'Teacher'))->withSession(['school_id' => $off->id])
        ->get('/sis/bookings')->assertNotFound();
});
