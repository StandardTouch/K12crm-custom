<?php

use App\Models\Application;
use App\Models\ApplicationForm;
use App\Models\ApplicationStatusHistory;
use App\Models\Campus;
use App\Models\Grade;

beforeEach(function () {
    $this->school = makeSchool('prefill');
    $this->manager = staffIn($this->school, 'Admissions manager');
    inSchool($this->school, function () {
        $this->form = ApplicationForm::create(['name' => 'Parent', 'audience' => 'parent', 'status' => 'published', 'version' => 1, 'schema' => ['steps' => [['title' => 'Child', 'fields' => [
            ['key' => 'student_first_name', 'label' => 'First name', 'type' => 'text', 'required' => true],
            ['key' => 'nationality', 'label' => 'Nationality', 'type' => 'text', 'required' => true],
        ]]]]]);
        $this->ids = ['campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id];
    });
    $this->actingAs($this->manager)->withSession(['school_id' => $this->school->id]);
});

it('fills the answers and form from the inquiry and keeps a two word last name', function () {
    $inquiry = inquiryIn($this->school, ['child_name' => 'Ali  Al Ali', 'child_dob' => '2018-03-02']);
    $this->post("/inquiries/{$inquiry->id}/convert", $this->ids)->assertSessionHasNoErrors();
    inSchool($this->school, function () {
        $app = Application::first();
        expect($app->form_id)->toBe($this->form->id)
            ->and($app->answers)->toEqual(['student_first_name' => 'Ali', 'student_last_name' => 'Al Ali', 'date_of_birth' => '2018-03-02'])
            ->and($app->student->last_name)->toBe('Al Ali');
    });
});

it('needs a reason to submit with required fields empty, then records it', function () {
    $app = applicationIn($this->school, 'Application Started');
    $this->post("/applications/{$app->id}/stage", ['stage' => 'Application Submitted'])->assertSessionHasErrors('reason');
    inSchool($this->school, fn () => expect($app->fresh()->stage)->toBe('Application Started')->and(ApplicationStatusHistory::count())->toBe(0));

    $this->post("/applications/{$app->id}/stage", ['stage' => 'Application Submitted', 'reason' => 'Paper form is on file'])->assertSessionHasNoErrors();
    inSchool($this->school, fn () => expect($app->fresh()->stage)->toBe('Application Submitted')
        ->and($app->fresh()->submitted_at)->not->toBeNull()
        ->and(ApplicationStatusHistory::first()->reason)->toBe('Paper form is on file'));
});

it('does not block a return to Submitted from Documents Pending', function () {
    $app = applicationIn($this->school, 'Documents Pending');
    $this->post("/applications/{$app->id}/stage", ['stage' => 'Application Submitted'])->assertSessionHasNoErrors();
});
