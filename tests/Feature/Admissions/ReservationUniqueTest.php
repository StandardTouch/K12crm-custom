<?php

use App\Models\Message;
use App\Models\SeatCapacity;
use App\Models\SeatReservation;
use App\Models\WaitlistEntry;
use App\Services\Seats;

beforeEach(function () {
    $this->school = makeSchool('alpha');
    $this->app1 = applicationIn($this->school, 'Admission Approved');
});

function capacityFor($school, $app, int $max = 2): SeatCapacity
{
    return inSchool($school, fn () => SeatCapacity::create([
        'campus_id' => $app->campus_id, 'grade_id' => $app->grade_id, 'academic_year' => 2027, 'max_seats' => $max, 'enrolled' => 0,
    ]));
}

it('holds one reservation and one waitlist place per application', function () {
    capacityFor($this->school, $this->app1);
    inSchool($this->school, function () {
        expect(Seats::reserve($this->app1)['ok'])->toBeTrue();
        $second = Seats::reserve($this->app1);
        expect($second['ok'])->toBeFalse()->and($second['reason'])->toContain('already holds a seat')
            ->and(SeatReservation::count())->toBe(1);

        expect(Seats::addToWaitlist($this->app1)['created'])->toBeTrue()
            ->and(Seats::addToWaitlist($this->app1)['created'])->toBeFalse()
            ->and(WaitlistEntry::count())->toBe(1);
    });
});

it('explains a waitlist request when no capacity is set', function () {
    $manager = staffIn($this->school, 'Admissions manager');

    $this->actingAs($manager)->withSession(['school_id' => $this->school->id])
        ->post("/applications/{$this->app1->id}/waitlist")->assertSessionHasErrors('seat');
});

it('expires reservations in every school and moves each waitlist', function () {
    $other = makeSchool('bravo');
    $entries = [];
    foreach ([$this->school, $other] as $school) {
        $holder = applicationIn($school, 'Admission Approved');
        $waiting = applicationIn($school, 'Admission Approved');
        $cap = capacityFor($school, $holder, 1);
        $entries[$school->id] = inSchool($school, function () use ($cap, $holder, $waiting) {
            SeatReservation::create(['application_id' => $holder->id, 'seat_capacity_id' => $cap->id, 'expires_at' => now()->subDay()]);

            return Seats::addToWaitlist($waiting)['entry'];
        });
    }

    expect(Seats::releaseExpiredForAllSchools())->toBe(2);

    foreach ($entries as $schoolId => $entry) {
        expect(WaitlistEntry::withoutGlobalScopes()->find($entry->id)->status)->toBe('Offered')
            ->and(Message::withoutGlobalScopes()->where('idempotency_key', 'waitlist:'.$entry->id)->value('school_id'))->toBe($schoolId);
    }
});
