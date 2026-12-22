<?php

use App\Models\Appointment;
use App\Models\Campus;
use App\Models\Message;
use App\Services\AppointmentConfirmations;
use App\Services\AppointmentReminders;

beforeEach(function () {
    $this->school = makeSchool('tours');
    $this->officer = staffIn($this->school, 'Admissions officer');
    $this->inquiry = inquiryIn($this->school, ['email' => 'tour@example.test']);
    $this->campus = inSchool($this->school, fn () => Campus::first()->id);
    $this->actingAs($this->officer)->withSession(['school_id' => $this->school->id]);
});

function bookTour($test, array $extra = [])
{
    return $test->post('/calendar', $extra + ['type' => 'tour', 'campus_id' => $test->campus, 'inquiry_id' => $test->inquiry->id,
        'starts_at' => now()->addHours(24)->addMinutes(5)->toDateTimeString(), 'duration_minutes' => 30]);
}

it('books a tour on an inquiry, moves it to Tour Booked and confirms once', function () {
    bookTour($this)->assertSessionHasNoErrors();
    inSchool($this->school, function () {
        $appt = Appointment::first();
        expect($this->inquiry->fresh()->status)->toBe('Tour Booked')
            ->and($appt->subject_id)->toBe($this->inquiry->id)
            ->and($this->inquiry->activities()->where('body', 'like', 'Booked:%')->exists())->toBeTrue();
        AppointmentConfirmations::send($appt);
        expect(Message::where('idempotency_key', 'like', 'appt-booked:%')->count())->toBe(1)
            // WhatsApp templates are not approved, so the message goes by SMS.
            ->and(Message::where('idempotency_key', 'like', 'appt-booked:%')->first()->channel)->toBe('sms')
            ->and(AppointmentReminders::run())->toBe(1);
    });
});

it('gives 404 for another school inquiry or appointment', function () {
    $other = makeSchool('tours-b');
    $foreign = inquiryIn($other);
    bookTour($this, ['inquiry_id' => $foreign->id])->assertNotFound();
    $appt = inSchool($other, fn () => Appointment::create(['type' => 'tour', 'campus_id' => Campus::first()->id, 'title' => 'T', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()]));
    $this->post("/appointments/{$appt->id}/status", ['status' => 'Attended'])->assertNotFound();
});

it('lets an officer mark only their own appointment', function () {
    bookTour($this)->assertSessionHasNoErrors();
    $appt = inSchool($this->school, fn () => Appointment::first());
    $this->post("/appointments/{$appt->id}/status", ['status' => 'Attended'])->assertSessionHasNoErrors();
    inSchool($this->school, function () use ($appt) {
        expect($appt->fresh()->status)->toBe('Attended')
            ->and($this->inquiry->activities()->where('type', 'visit')->exists())->toBeTrue();
        $appt->update(['assignee_id' => null]);
    });
    $reviewer = staffIn($this->school, 'Academic reviewer');
    $this->actingAs($reviewer)->withSession(['school_id' => $this->school->id])
        ->post("/appointments/{$appt->id}/status", ['status' => 'No-show'])->assertForbidden();
});
