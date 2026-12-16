<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\SeatCapacity;
use App\Models\SeatReservation;
use App\Models\ApplicationStatusHistory;
use App\Services\Pipeline;
use App\Services\Seats;
use App\Support\Tenant;
use Illuminate\Validation\ValidationException;

function appIn($school, string $stage = 'Application Started'): Application
{
    Tenant::set($school);
    [$family, , $student] = familyIn($school, 'Pipe'.random_int(1, 99999));
    $app = Application::create([
        'ref_no' => 'APP-'.random_int(1, 999999), 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => 2027, 'stage' => $stage,
    ]);
    return $app;
}

it('blocks a stage move that is not in the allowed list, and writes no history', function () {
    $school = makeSchool('alpha');
    $officer = staffIn($school, 'Admissions officer');
    $app = appIn($school, 'Application Started');

    Tenant::set($school);
    $this->actingAs($officer);
    expect(fn () => Pipeline::move($app, 'Enrolled', $officer->id))->toThrow(ValidationException::class);
    expect(ApplicationStatusHistory::count())->toBe(0);
});

it('needs the approve permission to approve an admission, and records history when allowed', function () {
    $school = makeSchool('alpha');
    $officer = staffIn($school, 'Admissions officer');
    $principal = staffIn($school, 'Principal');
    $app = appIn($school, 'Under Review');

    Tenant::set($school);
    $this->actingAs($officer);
    expect(fn () => Pipeline::move($app, 'Admission Approved', $officer->id))->toThrow(\Illuminate\Auth\Access\AuthorizationException::class);

    $this->actingAs($principal);
    Pipeline::move($app->fresh(), 'Admission Approved', $principal->id, 'Strong file');
    $h = ApplicationStatusHistory::where('application_id', $app->id)->first();
    expect($h->from_stage)->toBe('Under Review')->and($h->to_stage)->toBe('Admission Approved')->and($h->user_id)->toBe($principal->id);
    Tenant::clear();
});

it('releases an expired seat reservation', function () {
    $school = makeSchool('alpha');
    Tenant::set($school);
    $app = appIn($school, 'Admission Approved');
    $cap = SeatCapacity::create(['campus_id' => $app->campus_id, 'grade_id' => $app->grade_id, 'academic_year' => 2027, 'max_seats' => 1, 'enrolled' => 0]);
    $r = SeatReservation::create(['application_id' => $app->id, 'seat_capacity_id' => $cap->id, 'expires_at' => now()->subDay()]);

    expect($cap->availableSeats())->toBe(1);
    Seats::releaseExpired();
    expect($r->fresh()->status)->toBe('Expired');
    expect($cap->fresh()->availableSeats())->toBe(1);
    Tenant::clear();
});

it('blocks a reservation when the grade is full and offers the waitlist', function () {
    $school = makeSchool('alpha');
    Tenant::set($school);
    $app1 = appIn($school, 'Admission Approved');
    $app2 = appIn($school, 'Admission Approved');
    SeatCapacity::create(['campus_id' => $app1->campus_id, 'grade_id' => $app1->grade_id, 'academic_year' => 2027, 'max_seats' => 1, 'enrolled' => 0]);

    expect(Seats::reserve($app1)['ok'])->toBeTrue();
    $second = Seats::reserve($app2);
    expect($second['ok'])->toBeFalse()->and($second['waitlist'])->toBeTrue();
    Tenant::clear();
});
