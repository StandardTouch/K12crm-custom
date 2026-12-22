<?php

use App\Models\Appointment;
use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;

beforeEach(function () {
    $this->a = makeSchool('visit-iso-a');
    $this->b = makeSchool('visit-iso-b');
    $this->session = ['school_id' => $this->a->id];

    [$this->familyA, $this->guardianA, $studentA] = familyIn($this->a, 'Alpha');
    [$this->familyB, , $studentB] = familyIn($this->b, 'Bravo');

    $this->aCampus = inSchool($this->a, fn () => Campus::query()->value('id'));
    $this->aGrade = inSchool($this->a, fn () => Grade::query()->value('id'));
    $this->bCampus = inSchool($this->b, fn () => Campus::query()->value('id'));
    $this->bGrade = inSchool($this->b, fn () => Grade::query()->value('id'));

    $this->appA = inSchool($this->a, fn () => Application::create([
        'ref_no' => 'APP-VIS-A', 'student_id' => $studentA->id, 'family_id' => $this->familyA->id,
        'campus_id' => $this->aCampus, 'grade_id' => $this->aGrade, 'academic_year' => '2027', 'stage' => 'Application Started',
    ]));
    $this->appB = inSchool($this->b, fn () => Application::create([
        'ref_no' => 'APP-VIS-B', 'student_id' => $studentB->id, 'family_id' => $this->familyB->id,
        'campus_id' => $this->bCampus, 'grade_id' => $this->bGrade, 'academic_year' => '2027', 'stage' => 'Application Started',
    ]));

    $this->openA = inSchool($this->a, fn () => Appointment::create([
        'type' => 'tour', 'title' => 'Open tour A', 'status' => 'Booked', 'campus_id' => $this->aCampus,
        'starts_at' => now()->addDays(4), 'ends_at' => now()->addDays(4)->addHour(), 'capacity' => 1,
    ]));
    $this->openB = inSchool($this->b, fn () => Appointment::create([
        'type' => 'tour', 'title' => 'Open tour B', 'status' => 'Booked', 'campus_id' => $this->bCampus,
        'starts_at' => now()->addDays(4), 'ends_at' => now()->addDays(4)->addHour(), 'capacity' => 1,
    ]));
    $this->bookedB = inSchool($this->b, fn () => Appointment::create([
        'type' => 'tour', 'title' => 'Taken tour B', 'status' => 'Booked', 'campus_id' => $this->bCampus,
        'starts_at' => now()->addDays(5), 'ends_at' => now()->addDays(5)->addHour(), 'capacity' => 1,
        'subject_type' => $this->appB->getMorphClass(), 'subject_id' => $this->appB->id,
    ]));
});

it('the dashboard shows only open slots of this school, with no title', function () {
    $response = $this->actingAs($this->guardianA, 'parent')->withSession($this->session)->get('/parent');

    $response->assertOk();
    $slots = collect($response->viewData('page')['props']['slots']);

    expect($slots->pluck('id')->all())->toBe([$this->openA->id])
        ->and($slots->first())->not->toHaveKey('title');
});

it('a parent books an open slot and the title carries the child\'s name', function () {
    $this->actingAs($this->guardianA, 'parent')->withSession($this->session)
        ->post('/parent/applications/'.$this->appA->id.'/book', ['appointment_id' => $this->openA->id])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/parent');

    $booked = inSchool($this->a, fn () => Appointment::find($this->openA->id));
    expect($booked->subject_id)->toBe($this->appA->id)
        ->and($booked->title)->toContain('Alpha');
});

it('a booking for an appointment id from another school is refused and leaves it unchanged', function () {
    $this->actingAs($this->guardianA, 'parent')->withSession($this->session)
        ->post('/parent/applications/'.$this->appA->id.'/book', ['appointment_id' => $this->openB->id])
        ->assertSessionHasErrors('appointment');

    expect(inSchool($this->b, fn () => Appointment::find($this->openB->id))->subject_id)->toBeNull();
});

it('a parent of school A cannot book for a school B application (404)', function () {
    $this->actingAs($this->guardianA, 'parent')->withSession($this->session)
        ->post('/parent/applications/'.$this->appB->id.'/book', ['appointment_id' => $this->openA->id])
        ->assertNotFound();

    expect(inSchool($this->a, fn () => Appointment::find($this->openA->id))->subject_id)->toBeNull();
});

it('an already booked slot in school B is never listed to school A parents', function () {
    $response = $this->actingAs($this->guardianA, 'parent')->withSession($this->session)->get('/parent');

    expect(collect($response->viewData('page')['props']['slots'])->pluck('id')->all())
        ->not->toContain($this->bookedB->id)
        ->not->toContain($this->openB->id);
});
