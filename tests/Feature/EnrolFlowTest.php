<?php

use App\Models\ApplicationStatusHistory;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\SeatCapacity;
use App\Models\Section;

beforeEach(function () {
    $this->school = makeSchool('enrol-a');
    $this->principal = staffIn($this->school, 'Principal');
    $this->app1 = applicationIn($this->school, 'Offer Accepted');
    $this->actingAs($this->principal)->withSession(['school_id' => $this->school->id]);
});

function seatFor($test, int $max, int $enrolled = 0)
{
    return inSchool($test->school, fn () => SeatCapacity::create(['campus_id' => $test->app1->campus_id, 'grade_id' => $test->app1->grade_id, 'academic_year' => 2027, 'max_seats' => $max, 'enrolled' => $enrolled]));
}

$override = ['override_reason' => 'Checked on paper at the desk'];

it('walks the remaining stages with one history row each and one parent message', function () use ($override) {
    $cap = seatFor($this, 5);
    $this->post("/applications/{$this->app1->id}/enrol", $override)->assertSessionHasNoErrors();
    inSchool($this->school, function () use ($cap) {
        expect($this->app1->fresh()->stage)->toBe('Enrolled')
            ->and(ApplicationStatusHistory::orderBy('id')->pluck('to_stage')->all())->toBe(['Payment Pending', 'Registration Pending', 'Enrolled'])
            ->and(ApplicationStatusHistory::first()->reason)->toContain('Checked on paper')
            ->and(Message::where('idempotency_key', 'like', 'stage:%')->count())->toBe(1)
            ->and($cap->fresh()->enrolled)->toBe(1);
    });
});

it('is blocked by an unpaid invoice, open checklist items or a full grade', function () use ($override) {
    $this->post("/applications/{$this->app1->id}/enrol")->assertSessionHasErrors('override_reason');
    seatFor($this, 1, 1);
    $this->post("/applications/{$this->app1->id}/enrol", $override)->assertSessionHasErrors('seat');
    inSchool($this->school, function () {
        expect($this->app1->fresh()->stage)->toBe('Offer Accepted')->and(ApplicationStatusHistory::count())->toBe(0);
        Invoice::create(['application_id' => $this->app1->id, 'number' => 'INV-E1', 'currency' => 'AED', 'subtotal_minor' => 100, 'vat_minor' => 0, 'total_minor' => 100, 'status' => 'Unpaid']);
    });
    $this->post("/applications/{$this->app1->id}/enrol", $override)->assertSessionHasErrors('payment');
});

it('places into the chosen section and rejects a full or foreign one', function () use ($override) {
    [$full, $open] = inSchool($this->school, function () {
        $base = ['campus_id' => $this->app1->campus_id, 'grade_id' => $this->app1->grade_id, 'academic_year' => 2027, 'max_seats' => 1];

        return [Section::create($base + ['name' => 'A', 'enrolled' => 1]), Section::create($base + ['name' => 'B'])];
    });
    $this->post("/applications/{$this->app1->id}/enrol", $override + ['section_id' => $full->id])->assertSessionHasErrors('section_id');
    $this->post("/applications/{$this->app1->id}/enrol", $override + ['section_id' => 999999])->assertSessionHasErrors('section_id');
    $this->post("/applications/{$this->app1->id}/enrol", $override + ['section_id' => $open->id])->assertSessionHasNoErrors();
    inSchool($this->school, fn () => expect($this->app1->fresh()->section_id)->toBe($open->id));
});

it('needs applications.approve, also through the stage menu, and hides other schools', function () use ($override) {
    $manager = staffIn($this->school, 'Admissions officer');
    $this->actingAs($manager)->withSession(['school_id' => $this->school->id]);
    $this->post("/applications/{$this->app1->id}/enrol", $override)->assertForbidden();
    $this->post("/applications/{$this->app1->id}/stage", ['stage' => 'Enrolled'])->assertForbidden();

    $this->actingAs(staffIn($this->school, 'Admissions manager'))->withSession(['school_id' => $this->school->id]);
    $this->post("/applications/{$this->app1->id}/stage", ['stage' => 'Enrolled'])->assertSessionHasErrors('override_reason');
    $foreign = applicationIn(makeSchool('enrol-b'), 'Offer Accepted');
    $this->post("/applications/{$foreign->id}/enrol", $override)->assertNotFound();
});
