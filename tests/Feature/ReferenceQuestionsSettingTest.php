<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\ReferenceRequest;
use App\Services\References;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('refq');
    $this->admin = staffIn($this->school, 'School administrator', 'admin@refq.test');
    $this->officer = staffIn($this->school, 'Admissions officer', 'officer@refq.test');
    $this->session = ['school_id' => $this->school->id];
    Tenant::set($this->school);
    [$family, , $student] = familyIn($this->school, 'Ref');
    $this->application = Application::create([
        'ref_no' => 'APP-RQ-1', 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Under Review',
    ]);
    Tenant::clear();
});

afterEach(fn () => Tenant::clear());

it('uses the built-in questions until the school sets its own', function () {
    expect(inSchool(\App\Models\School::find($this->school->id), fn () => References::questions()))->toBe(References::QUESTIONS);
});

it('lets a settings editor set the questions, and new requests carry them', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/forms/reference-questions', ['questions' => [
            ['en' => 'How does the student handle homework?', 'ar' => 'كيف يتعامل الطالب مع الواجبات؟'],
            ['en' => 'Would you teach this student again?', 'ar' => ''],
        ]])->assertRedirect();

    $sent = inSchool(\App\Models\School::find($this->school->id), fn () => References::send($this->application, 'Mr Referee', 'referee@example.test', null));
    $asked = array_column($sent['request']->questions, 'en');

    expect($asked)->toBe(['How does the student handle homework?', 'Would you teach this student again?']);
});

it('keeps the questions a request was sent with, even if the school changes its list later', function () {
    inSchool(\App\Models\School::find($this->school->id), fn () => References::saveQuestions([['en' => 'First question', 'ar' => '']]));
    $sent = inSchool(\App\Models\School::find($this->school->id), fn () => References::send($this->application, 'Mr Referee', 'referee@example.test', null));

    inSchool(\App\Models\School::find($this->school->id), fn () => References::saveQuestions([['en' => 'A different question', 'ar' => '']]));

    expect(ReferenceRequest::withoutGlobalScopes()->find($sent['request']->id)->questions[0]['en'])->toBe('First question');
});

it('refuses an empty question, and a finance officer cannot edit them', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/forms/reference-questions', ['questions' => [['en' => '']]])->assertSessionHasErrors('questions.0.en');

    $this->actingAs($this->officer)->withSession($this->session)
        ->post('/forms/reference-questions', ['questions' => [['en' => 'Anything?']]])->assertForbidden();
});
