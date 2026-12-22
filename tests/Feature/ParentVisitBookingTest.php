<?php

use App\Models\Appointment;
use App\Models\ApplicationStatusHistory;
use App\Models\Campus;
use App\Models\Guardian;
use App\Models\Message;

beforeEach(function () {
    $this->school = makeSchool('visits');
    $this->app1 = applicationIn($this->school, 'Application Started');
    $this->parent = inSchool($this->school, fn () => Guardian::where('family_id', $this->app1->family_id)->first());
    $this->slot = inSchool($this->school, fn () => Appointment::create(['type' => 'tour', 'campus_id' => Campus::first()->id, 'title' => 'Tour', 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addMinutes(30)]));
});

it('books without moving the stage and confirms once', function () {
    $this->actingAs($this->parent, 'parent')->post("/parent/applications/{$this->app1->id}/book", ['appointment_id' => $this->slot->id])->assertSessionHasNoErrors();
    inSchool($this->school, function () {
        expect($this->app1->fresh()->stage)->toBe('Application Started')
            ->and(ApplicationStatusHistory::count())->toBe(0)
            ->and($this->slot->fresh()->subject_id)->toBe($this->app1->id)
            ->and(Message::where('idempotency_key', 'like', "appt-booked:{$this->slot->id}:%")->count())->toBe(1);
    });
});

it('refuses a slot already linked to another application', function () {
    $other = applicationIn($this->school);
    inSchool($this->school, fn () => $this->slot->update(['subject_type' => $other->getMorphClass(), 'subject_id' => $other->id]));
    $this->actingAs($this->parent, 'parent')->post("/parent/applications/{$this->app1->id}/book", ['appointment_id' => $this->slot->id])->assertSessionHasErrors('appointment');
});
