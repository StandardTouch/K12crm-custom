<?php

use App\Models\Application;
use App\Models\InquiryStatusHistory;
use App\Models\Student;

beforeEach(function () {
    $this->alpha = makeSchool('alpha');
    $this->bravo = makeSchool('bravo');
    $this->officer = staffIn($this->alpha, 'Admissions officer');
    $this->lead = inquiryIn($this->alpha);
    [$this->campusId, $this->gradeId] = inSchool($this->alpha, fn () => [\App\Models\Campus::first()->id, \App\Models\Grade::first()->id]);
});

function convertAs($test, $user, $school, $inquiry, array $extra = [])
{
    return $test->actingAs($user)->withSession(['school_id' => $school->id])
        ->post("/inquiries/{$inquiry->id}/convert", array_merge(['campus_id' => test()->campusId, 'grade_id' => test()->gradeId], $extra));
}

it('does not create a second application when the same inquiry is converted twice', function () {
    $first = convertAs($this, $this->officer, $this->alpha, $this->lead);
    $first->assertRedirect();
    $appId = Application::withoutGlobalScopes()->where('inquiry_id', $this->lead->id)->value('id');

    $studentsBefore = Student::withoutGlobalScopes()->count();
    $second = convertAs($this, $this->officer, $this->alpha, $this->lead);

    expect(Application::withoutGlobalScopes()->where('inquiry_id', $this->lead->id)->count())->toBe(1);
    expect(Student::withoutGlobalScopes()->count())->toBe($studentsBefore);
    $second->assertRedirect('/applications/'.$appId);
});

it('stores the academic year from the form, and next year when none is given', function () {
    convertAs($this, $this->officer, $this->alpha, $this->lead, ['academic_year' => now()->year])->assertRedirect();
    expect(Application::withoutGlobalScopes()->where('inquiry_id', $this->lead->id)->value('academic_year'))->toBe(now()->year);

    $other = inquiryIn($this->alpha);
    convertAs($this, $this->officer, $this->alpha, $other)->assertRedirect();
    expect(Application::withoutGlobalScopes()->where('inquiry_id', $other->id)->value('academic_year'))->toBe(now()->year + 1);
});

it('writes a history row to Application Started by the officer and links the family', function () {
    convertAs($this, $this->officer, $this->alpha, $this->lead)->assertRedirect();

    $row = InquiryStatusHistory::withoutGlobalScopes()->where('inquiry_id', $this->lead->id)->where('to_status', 'Application Started')->sole();
    expect($row->user_id)->toBe($this->officer->id);
    expect($this->lead->fresh()->family_id)->not->toBeNull();
});

it('shows the inquiry its own application on the inquiry page', function () {
    convertAs($this, $this->officer, $this->alpha, $this->lead)->assertRedirect();
    $appId = Application::withoutGlobalScopes()->where('inquiry_id', $this->lead->id)->value('id');

    $this->actingAs($this->officer)->withSession(['school_id' => $this->alpha->id])
        ->get("/inquiries/{$this->lead->id}")
        ->assertInertia(fn ($page) => $page->where('application.id', $appId));
});

it('returns 404 when another school converts the inquiry', function () {
    $bravoOfficer = staffIn($this->bravo, 'Admissions officer');
    $this->actingAs($bravoOfficer)->withSession(['school_id' => $this->bravo->id])
        ->post("/inquiries/{$this->lead->id}/convert", ['campus_id' => $this->campusId, 'grade_id' => $this->gradeId])
        ->assertNotFound();
});
