<?php

use App\Models\Message;
use App\Models\ReenrolmentRecord;
use App\Models\Student;
use App\Services\Reenrolment;
use App\Support\Tenant;

/** Only students with a current grade are invited, so each one gets an Enrolled application for this year. */
function enrolAll($school): void
{
    inSchool($school, function () {
        foreach (Student::doesntHave('applications')->get() as $s) {
            \App\Models\Application::create([
                'ref_no' => 'APP-R-'.random_int(1, 9999999), 'student_id' => $s->id, 'family_id' => $s->family_id,
                'campus_id' => \App\Models\Campus::first()->id, 'grade_id' => \App\Models\Grade::first()->id, 'academic_year' => 2026, 'stage' => 'Enrolled',
            ]);
        }
    });
}

it('creates one record per student and sends each invitation once', function () {
    $school = makeSchool('reenrol-send');
    familyIn($school, 'Alpha');
    enrolAll($school);
    Tenant::set($school);
    $cycle = Reenrolment::openCycle(2027, null, null, 0);
    Reenrolment::openCycle(2027, null, null, 0);

    expect($cycle->records()->count())->toBe(Student::count());

    $record = $cycle->records()->first();
    $user = staffIn($school, 'Admissions manager');
    Tenant::set($school);
    Reenrolment::send($record, $user->id);
    Reenrolment::send($record, $user->id);

    expect($record->fresh()->status)->toBe('Sent')
        ->and(Message::where('idempotency_key', 'reenrol:'.$record->id)->count())->toBe(1);
});

it('lets a parent confirm once and refuses a second answer', function () {
    $school = makeSchool('reenrol-once');
    [$family, $parent] = familyIn($school, 'Alpha');
    enrolAll($school);
    Tenant::set($school);
    $cycle = Reenrolment::openCycle(2027, null, null, 150000);
    $record = $cycle->records()->where('family_id', $family->id)->first();

    $this->actingAs($parent, 'parent')->post('/parent/reenrolment/'.$record->id.'/confirm', ['needs_transport' => true])->assertRedirect();
    $this->actingAs($parent, 'parent')->post('/parent/reenrolment/'.$record->id.'/not-returning', ['reason' => 'Moving'])->assertStatus(409);

    $fresh = $record->fresh();
    expect($fresh->status)->toBe('Confirmed')
        ->and($fresh->needs_transport)->toBeTrue()
        ->and($fresh->deposit_minor)->toBe(150000);
});

it('stops a parent answering for another family', function () {
    $school = makeSchool('reenrol-iso');
    [$famA, $parentA] = familyIn($school, 'Alpha');
    enrolAll($school);
    [$famB] = familyIn($school, 'Bravo');
    enrolAll($school);
    Tenant::set($school);
    $cycle = Reenrolment::openCycle(2027, null, null, 0);
    $recordB = $cycle->records()->where('family_id', $famB->id)->first();

    $this->actingAs($parentA, 'parent')->post('/parent/reenrolment/'.$recordB->id.'/confirm', [])->assertNotFound();
    expect($recordB->fresh()->status)->toBe('Not sent');
});

it('records a family that is not returning, with the reason', function () {
    $school = makeSchool('reenrol-leave');
    [$family] = familyIn($school, 'Alpha');
    enrolAll($school);
    Tenant::set($school);
    $cycle = Reenrolment::openCycle(2027, null, null, 0);
    $record = $cycle->records()->where('family_id', $family->id)->first();

    Reenrolment::notReturning($record, 'Relocating abroad');

    expect(ReenrolmentRecord::find($record->id))->status->toBe('Not returning')->reason->toBe('Relocating abroad');
});

it('shows the parent their own re-enrolment page', function () {
    $school = makeSchool('reenrol-page');
    [$family, $parent] = familyIn($school, 'Alpha');
    enrolAll($school);
    Tenant::set($school);
    Reenrolment::openCycle(2027, null, null, 0);

    $this->actingAs($parent, 'parent')->get('/parent/reenrolment')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Parent/Reenrolment', false)->has('records', 1));
});
