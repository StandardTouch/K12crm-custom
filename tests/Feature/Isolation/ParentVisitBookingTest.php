<?php

use App\Models\Appointment;
use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('visits');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    $campus = Campus::first();
    $grade = Grade::first();

    [$this->familyA, $this->guardianA, $studentA] = familyIn($this->school, 'Alpha');
    [$this->familyB, $this->guardianB, $studentB] = familyIn($this->school, 'Bravo');
    $make = fn ($family, $student, $ref) => Application::create([
        'ref_no' => $ref, 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => $campus->id, 'grade_id' => $grade->id, 'academic_year' => '2027', 'stage' => 'Application Started',
    ]);
    $this->appA = $make($this->familyA, $studentA, 'APP-V-A');
    $this->appB = $make($this->familyB, $studentB, 'APP-V-B');

    $slot = fn ($extra = []) => Appointment::create(array_merge([
        'type' => 'tour', 'title' => 'School tour', 'status' => 'Booked', 'campus_id' => $campus->id,
        'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHour(), 'capacity' => 1,
    ], $extra));
    $this->openSlot = $slot();
    $this->takenSlot = $slot([
        'title' => 'Tour · Secret Child', 'subject_type' => $this->appB->getMorphClass(), 'subject_id' => $this->appB->id,
    ]);
    $this->staffMeeting = $slot(['type' => 'staff_meeting', 'title' => 'Internal staff meeting']);
    Tenant::clear();
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(null);
});

it('shows a parent only open visit slots and never another family booking', function () {
    $response = $this->actingAs($this->guardianA, 'parent')->withSession($this->session)->get('/parent');

    $response->assertOk();
    $slots = collect($response->viewData('page')['props']['slots']);
    expect($slots->pluck('id')->all())->toBe([$this->openSlot->id]);
    expect(json_encode($response->viewData('page')['props']['slots']))->not->toContain('Secret Child');
    expect($slots->first())->not->toHaveKey('title');
});

it('lets a parent claim an open slot and refuses a slot another family already holds', function () {
    $this->actingAs($this->guardianA, 'parent')->withSession($this->session)
        ->post('/parent/applications/'.$this->appA->id.'/book', ['appointment_id' => $this->takenSlot->id])
        ->assertSessionHasErrors('appointment');

    $this->actingAs($this->guardianA, 'parent')->withSession($this->session)
        ->post('/parent/applications/'.$this->appA->id.'/book', ['appointment_id' => $this->staffMeeting->id])
        ->assertSessionHasErrors('appointment');

    $this->actingAs($this->guardianA, 'parent')->withSession($this->session)
        ->post('/parent/applications/'.$this->appA->id.'/book', ['appointment_id' => $this->openSlot->id])
        ->assertSessionHasNoErrors()->assertRedirect('/parent');

    Tenant::set($this->school);
    expect($this->takenSlot->fresh()->subject_id)->toBe($this->appB->id);
    expect($this->openSlot->fresh()->subject_id)->toBe($this->appA->id);
    Tenant::clear();
});

it('does not let a second family take a slot that was just booked', function () {
    $this->actingAs($this->guardianA, 'parent')->withSession($this->session)
        ->post('/parent/applications/'.$this->appA->id.'/book', ['appointment_id' => $this->openSlot->id]);

    $this->actingAs($this->guardianB, 'parent')->withSession($this->session)
        ->post('/parent/applications/'.$this->appB->id.'/book', ['appointment_id' => $this->openSlot->id])
        ->assertSessionHasErrors('appointment');

    Tenant::set($this->school);
    expect($this->openSlot->fresh()->subject_id)->toBe($this->appA->id);
    Tenant::clear();
});
