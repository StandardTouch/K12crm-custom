<?php

use App\Models\SeatCapacity;
use App\Models\Section;
use App\Models\StageTransition;
use App\Models\WaitlistEntry;
use App\Services\AdmissionStages;
use App\Services\Seats;

beforeEach(function () {
    $this->school = makeSchool('withdraw');
    $this->principal = staffIn($this->school, 'Admissions manager');
    $this->app1 = applicationIn($this->school, 'Enrolled');
    $this->section = inSchool($this->school, fn () => Section::create(['campus_id' => $this->app1->campus_id, 'grade_id' => $this->app1->grade_id, 'academic_year' => 2027, 'name' => 'A', 'max_seats' => 1, 'enrolled' => 1]));
    inSchool($this->school, fn () => $this->app1->update(['section_id' => $this->section->id]));
    $this->actingAs($this->principal)->withSession(['school_id' => $this->school->id]);
});

it('adds the Enrolled to Withdrawn move to existing schools', function () {
    inSchool($this->school, function () {
        AdmissionStages::ensure();
        StageTransition::where('from_key', 'Enrolled')->delete();
        (require database_path('migrations/2026_12_24_100100_add_enrolled_to_withdrawn_transition.php'))->up();
        expect(StageTransition::where('from_key', 'Enrolled')->where('to_key', 'Withdrawn')->exists())->toBeTrue();
    });
});

it('needs a reason, then frees the section place and offers it to the waitlist', function () {
    $waiting = applicationIn($this->school, 'Admission Approved');
    inSchool($this->school, function () use ($waiting) {
        SeatCapacity::create(['campus_id' => $this->app1->campus_id, 'grade_id' => $this->app1->grade_id, 'academic_year' => 2027, 'max_seats' => 1, 'enrolled' => 0]);
        Seats::addToWaitlist($waiting);
    });
    $this->post("/applications/{$this->app1->id}/stage", ['stage' => 'Withdrawn', 'reason' => 'short'])->assertSessionHasErrors('reason');
    $this->post("/applications/{$this->app1->id}/stage", ['stage' => 'Withdrawn', 'reason' => 'Family moved abroad'])->assertSessionHasNoErrors();
    inSchool($this->school, function () use ($waiting) {
        expect($this->app1->fresh()->stage)->toBe('Withdrawn')
            ->and($this->app1->fresh()->section_id)->toBeNull()
            ->and($this->section->fresh()->enrolled)->toBe(0)
            ->and(WaitlistEntry::where('application_id', $waiting->id)->first()->status)->toBe('Offered');
    });
});

it('refuses without applications.approve and never counts below zero', function () {
    $officer = staffIn($this->school, 'Admissions officer');
    $this->actingAs($officer)->withSession(['school_id' => $this->school->id])
        ->post("/applications/{$this->app1->id}/stage", ['stage' => 'Withdrawn', 'reason' => 'Family moved abroad'])->assertSessionHasErrors('stage');
    inSchool($this->school, function () {
        $this->section->update(['enrolled' => 0]);
        Seats::releaseEnrolment($this->app1);
        expect($this->section->fresh()->enrolled)->toBe(0);
    });
});
