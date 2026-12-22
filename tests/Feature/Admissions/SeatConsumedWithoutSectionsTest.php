<?php

use App\Models\SeatCapacity;
use App\Models\SeatReservation;
use App\Models\Section;
use App\Models\WaitlistEntry;
use App\Services\Pipeline;
use App\Services\Seats;

beforeEach(function () {
    $this->school = makeSchool('alpha');
    $this->principal = staffIn($this->school, 'Principal');
    $this->manager = staffIn($this->school, 'Admissions manager');
    $this->app1 = applicationIn($this->school, 'Registration Pending');
    $this->cap = inSchool($this->school, fn () => SeatCapacity::create([
        'campus_id' => $this->app1->campus_id, 'grade_id' => $this->app1->grade_id, 'academic_year' => 2027, 'max_seats' => 2, 'enrolled' => 0,
    ]));
});

function enrolAsPrincipal($test): void
{
    $test->actingAs($test->principal)->withSession(['school_id' => $test->school->id])
        ->post("/applications/{$test->app1->id}/enrol", ['override_reason' => 'Documents checked at the desk'])->assertSessionHasNoErrors();
}

it('uses up a seat when a grade has no sections', function () {
    inSchool($this->school, fn () => Seats::reserve($this->app1));
    enrolAsPrincipal($this);

    inSchool($this->school, function () {
        expect($this->cap->fresh()->enrolled)->toBe(1)
            ->and(SeatReservation::first()->status)->toBe('Converted')
            ->and($this->cap->fresh()->availableSeats())->toBe(1);
        $this->travel(8)->days();
        expect($this->cap->fresh()->availableSeats())->toBe(1);
    });
});

it('counts a section enrolment on the section only', function () {
    $section = inSchool($this->school, fn () => Section::create([
        'campus_id' => $this->app1->campus_id, 'grade_id' => $this->app1->grade_id, 'academic_year' => 2027, 'name' => 'A', 'max_seats' => 5,
    ]));
    enrolAsPrincipal($this);

    inSchool($this->school, fn () => expect($section->fresh()->enrolled)->toBe(1)->and($this->cap->fresh()->enrolled)->toBe(0));
});

it('frees the seat and offers it to the waitlist when an application is withdrawn', function () {
    $app2 = applicationIn($this->school, 'Admission Approved');
    inSchool($this->school, function () use ($app2) {
        Seats::reserve($this->app1);
        Seats::addToWaitlist($app2);
        $this->actingAs($this->manager);
        Pipeline::move($this->app1, 'Withdrawn', $this->manager->id, 'Family moved away');

        expect(SeatReservation::first()->status)->toBe('Released')
            ->and(WaitlistEntry::where('application_id', $app2->id)->first()->status)->toBe('Offered');
    });
});
