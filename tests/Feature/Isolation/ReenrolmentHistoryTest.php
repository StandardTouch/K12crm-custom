<?php

use App\Models\StatusChange;
use App\Models\ReenrolmentRecord;
use App\Services\Reenrolment;
use App\Services\StatusChanges;

beforeEach(function () {
    $this->school = makeSchool('reenrol-hist');
    $this->manager = staffIn($this->school, 'Admissions manager', 'manager@reenrol-hist.test');
    [$this->familyOne, $this->guardianOne] = familyIn($this->school, 'Hist One');
    [$this->familyTwo, $this->guardianTwo] = familyIn($this->school, 'Hist Two');
    $this->session = ['school_id' => $this->school->id];

    // A cycle only holds children who are enrolled now.
    inSchool($this->school, function () {
        foreach (\App\Models\Student::all() as $student) {
            \App\Models\Application::create([
                'ref_no' => 'APP-RH-'.$student->id, 'student_id' => $student->id, 'family_id' => $student->family_id,
                'campus_id' => \App\Models\Campus::first()->id, 'grade_id' => \App\Models\Grade::first()->id,
                'academic_year' => 2026, 'stage' => 'Enrolled',
            ]);
        }
    });

    $this->cycle = inSchool($this->school, fn () => Reenrolment::openCycle(2027, null, null, 0));
});

function historyRows(ReenrolmentRecord $record): array
{
    return StatusChange::withoutGlobalScopes()
        ->where('subject_type', $record->getMorphClass())->where('subject_id', $record->id)
        ->orderBy('id')->get(['from_status', 'to_status', 'actor_type', 'actor_id', 'reason'])->map->toArray()->all();
}

it('send and confirm write status changes with the staff member and the parent as actor', function () {
    $record = inSchool($this->school, fn () => $this->cycle->records()->where('family_id', $this->familyOne->id)->first());

    inSchool($this->school, fn () => Reenrolment::send($record, $this->manager->id));
    inSchool($this->school, fn () => Reenrolment::confirm($record->fresh(), false, null, $this->guardianOne->id));

    expect(historyRows($record))->toBe([
        ['from_status' => 'Not sent', 'to_status' => 'Sent', 'actor_type' => 'staff', 'actor_id' => $this->manager->id, 'reason' => null],
        ['from_status' => 'Sent', 'to_status' => 'Confirmed', 'actor_type' => 'parent', 'actor_id' => $this->guardianOne->id, 'reason' => null],
    ]);
});

it('not returning writes a parent status change with the reason', function () {
    $record = inSchool($this->school, fn () => $this->cycle->records()->where('family_id', $this->familyTwo->id)->first());

    inSchool($this->school, fn () => Reenrolment::notReturning($record, 'Moving abroad', $this->guardianTwo->id));

    $rows = historyRows($record);
    expect($rows)->toHaveCount(1)
        ->and($rows[0])->toMatchArray([
            'from_status' => 'Not sent', 'to_status' => 'Not returning', 'actor_type' => 'parent', 'actor_id' => $this->guardianTwo->id, 'reason' => 'Moving abroad',
        ]);
});

it('a system change, such as a leaver marked Not returning, is shown with no named actor', function () {
    $record = inSchool($this->school, fn () => $this->cycle->records()->where('family_id', $this->familyOne->id)->first());

    inSchool($this->school, function () use ($record) {
        StatusChanges::record($record, 'Sent', 'Not returning', 'system', null, 'Left school');
        $history = StatusChanges::forDisplay($record);

        expect($history[0])->toMatchArray(['from' => 'Sent', 'to' => 'Not returning', 'actor_type' => 'system', 'actor' => null, 'reason' => 'Left school']);
    });
});

it('the re-enrolment list shows each record its history', function () {
    $record = inSchool($this->school, fn () => $this->cycle->records()->where('family_id', $this->familyOne->id)->first());
    inSchool($this->school, fn () => Reenrolment::send($record, $this->manager->id));

    $response = $this->actingAs($this->manager)->withSession($this->session)->get('/reenrolment');

    $response->assertOk();
    $found = collect($response->viewData('page')['props']['records'])->firstWhere('id', $record->id);

    expect($found)->not->toBeNull()
        ->and(collect($found['history'])->pluck('to')->all())->toContain('Sent');
});
