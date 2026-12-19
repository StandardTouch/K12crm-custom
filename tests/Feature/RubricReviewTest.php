<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Review;
use App\Models\Rubric;
use App\Services\Assessments;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('rubrics');
    $this->reviewer = staffIn($this->school, 'Academic reviewer', 'rev@rubrics.test');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    [$this->family, , $student] = familyIn($this->school, 'Rub');
    $this->grade = Grade::first();
    $this->application = Application::create([
        'ref_no' => 'APP-RU-1', 'student_id' => $student->id, 'family_id' => $this->family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => $this->grade->id, 'academic_year' => '2027', 'stage' => 'Under Review',
    ]);
    $this->criteria = [
        ['key' => 'c1', 'label' => 'Academic', 'max' => 10, 'weight' => 2],
        ['key' => 'c2', 'label' => 'Social', 'max' => 5, 'weight' => 1],
    ];
    $this->default = Rubric::create(['name' => 'Default', 'grade_id' => null, 'pass_percent' => 60, 'criteria' => $this->criteria, 'is_active' => true]);
    Tenant::clear();
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(null);
});

it('uses the rubric for the grade over the school default', function () {
    Tenant::set($this->school);
    $grade = Rubric::create(['name' => 'Grade specific', 'grade_id' => $this->grade->id, 'pass_percent' => 70, 'criteria' => $this->criteria, 'is_active' => true]);
    $application = Application::find($this->application->id);

    expect(Assessments::rubricFor($application)->id)->toBe($grade->id);

    $otherGrade = Grade::create(['name' => 'Grade 99', 'sort_order' => 99]);
    [$family2, , $student2] = familyIn($this->school, 'Rub2');
    $other = Application::create([
        'ref_no' => 'APP-RU-2', 'student_id' => $student2->id, 'family_id' => $family2->id,
        'campus_id' => Campus::first()->id, 'grade_id' => $otherGrade->id, 'academic_year' => '2027', 'stage' => 'Under Review',
    ]);
    expect(Assessments::rubricFor($other)->id)->toBe($this->default->id);
    Tenant::clear();
});

it('scores a review against the rubric and stores the percentage', function () {
    $this->actingAs($this->reviewer)->withSession($this->session)
        ->post('/applications/'.$this->application->id.'/review', [
            'answers' => ['c1' => 8, 'c2' => 4], 'recommendation' => 'Accept', 'comment' => 'Strong',
        ])->assertRedirect();

    Tenant::set($this->school);
    $review = Review::where('application_id', $this->application->id)->first();
    // (8/10 * 2 + 4/5 * 1) / 3 = 80%
    expect((float) $review->percent)->toBe(80.0)
        ->and($review->rubric_id)->toBe($this->default->id)
        ->and($review->scores)->toBe(['c1' => 8, 'c2' => 4]);
    Tenant::clear();
});

it('refuses a score above the criterion max, or a missing criterion', function () {
    $this->actingAs($this->reviewer)->withSession($this->session)
        ->post('/applications/'.$this->application->id.'/review', [
            'answers' => ['c1' => 11, 'c2' => 4], 'recommendation' => 'Accept',
        ])->assertSessionHasErrors('answers');

    $this->actingAs($this->reviewer)->withSession($this->session)
        ->post('/applications/'.$this->application->id.'/review', [
            'answers' => ['c1' => 5], 'recommendation' => 'Accept',
        ])->assertSessionHasErrors('answers');
});

it('keeps the three-score review when there is no rubric', function () {
    Tenant::set($this->school);
    Rubric::query()->update(['is_active' => false]);
    Tenant::clear();

    $this->actingAs($this->reviewer)->withSession($this->session)
        ->post('/applications/'.$this->application->id.'/review', [
            'academic' => 7, 'readiness' => 6, 'fit' => 8, 'recommendation' => 'Waitlist',
        ])->assertRedirect();

    Tenant::set($this->school);
    expect(Review::where('application_id', $this->application->id)->value('total'))->toBe(21);
    Tenant::clear();
});
