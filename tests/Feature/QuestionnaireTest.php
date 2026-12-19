<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Questionnaire;
use App\Models\QuestionnaireResponse;
use App\Services\Questionnaires;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('quest');
    $this->admin = staffIn($this->school, 'School administrator', 'admin@quest.test');
    $this->finance = staffIn($this->school, 'Finance officer', 'fin@quest.test');
    $this->session = ['school_id' => $this->school->id];
    Tenant::set($this->school);
    [$family, , $student] = familyIn($this->school, 'Quest');
    $this->application = Application::create([
        'ref_no' => 'APP-QQ-1', 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Assessment Scheduled',
    ]);
    Tenant::clear();
});

afterEach(fn () => Tenant::clear());

function makeQuestionnaire(array $questions = null): Questionnaire
{
    return inSchool(test()->school, fn () => Questionnaire::create([
        'name' => 'Grade 3 check', 'status' => 'Draft',
        'questions' => Questionnaires::cleanQuestions($questions ?? [
            ['label' => 'Reading level', 'type' => 'scale', 'required' => true],
            ['label' => 'Can swim?', 'type' => 'yes_no'],
            ['label' => 'Preferred language', 'type' => 'choice', 'options' => ['Arabic', 'English']],
        ]),
    ]));
}

it('refuses a choice question with fewer than two options, and drops blank questions', function () {
    expect(fn () => Questionnaires::cleanQuestions([['label' => 'Pick one', 'type' => 'choice', 'options' => ['Only']]]))
        ->toThrow(Illuminate\Validation\ValidationException::class);

    $clean = Questionnaires::cleanQuestions([['label' => '   '], ['label' => 'Kept', 'type' => 'text']]);
    expect(array_column($clean, 'label'))->toBe(['Kept']);
});

it('records answers only after the questionnaire is published', function () {
    $q = makeQuestionnaire();

    expect(fn () => inSchool($this->school, fn () => Questionnaires::record($q, $this->application, ['q' => 1], null)))
        ->toThrow(Illuminate\Validation\ValidationException::class);
});

it('checks each answer against its question, and saves a good set', function () {
    $q = makeQuestionnaire();
    $key = fn (string $label) => 'q_'.substr(md5($label), 0, 8);

    $this->actingAs($this->admin)->withSession($this->session)->post('/questionnaires/'.$q->id.'/publish');
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/questionnaires/'.$q->id.'/applications/'.$this->application->id, ['answers' => [$key('Reading level') => '9']])
        ->assertSessionHasErrors($key('Reading level'));

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/questionnaires/'.$q->id.'/applications/'.$this->application->id, ['answers' => [
            $key('Reading level') => '4', $key('Can swim?') => 'Yes', $key('Preferred language') => 'Arabic',
        ]])->assertRedirect();

    $saved = inSchool($this->school, fn () => QuestionnaireResponse::where('application_id', $this->application->id)->first());
    expect($saved->answers[$key('Reading level')])->toBe('4')
        ->and($saved->answers[$key('Can swim?')])->toBe('yes');
});

it('lets an admin build and publish, and keeps finance officers out of the builder', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/questionnaires', ['name' => 'Entrance', 'questions' => [['label' => 'Favourite book', 'type' => 'text', 'required' => false]]])
        ->assertRedirect();
    expect(inSchool($this->school, fn () => Questionnaire::where('name', 'Entrance')->where('status', 'Draft')->exists()))->toBeTrue();

    $this->actingAs($this->finance)->withSession($this->session)
        ->post('/questionnaires', ['name' => 'Nope', 'questions' => [['label' => 'x', 'type' => 'text']]])->assertForbidden();
});

it('does not change a published questionnaire that already has answers', function () {
    $q = makeQuestionnaire();
    $key = 'q_'.substr(md5('Reading level'), 0, 8);
    $this->actingAs($this->admin)->withSession($this->session)->post('/questionnaires/'.$q->id.'/publish');
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/questionnaires/'.$q->id.'/applications/'.$this->application->id, ['answers' => [$key => '3']])->assertRedirect();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/questionnaires', ['id' => $q->id, 'name' => 'Changed', 'questions' => [['label' => 'New', 'type' => 'text']]])
        ->assertSessionHasErrors('name');
    expect(inSchool($this->school, fn () => Questionnaire::find($q->id)->name))->toBe('Grade 3 check');
});
