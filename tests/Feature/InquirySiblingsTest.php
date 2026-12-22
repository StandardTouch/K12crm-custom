<?php

use App\Models\Grade;
use App\Models\Inquiry;

function siblingPost($test, array $extra = [])
{
    return $test->post('/inquiries', array_merge([
        'parent_name' => 'Parent', 'source' => 'walk-in', 'phone' => '050 123 4567', 'phone_country' => 'AE',
        'children' => [
            ['child_name' => 'Sara', 'child_dob' => '2019-05-01', 'child_gender' => 'female'],
            ['child_name' => 'Omar', 'child_dob' => '2017-03-01', 'child_gender' => 'male'],
        ],
    ], $extra));
}

beforeEach(function () {
    $this->school = makeSchool('sib');
    $this->officer = staffIn($this->school, 'Admissions officer');
    $this->actingAs($this->officer)->withSession(['school_id' => $this->school->id]);
});

it('creates one inquiry per child in one family', function () {
    siblingPost($this)->assertSessionHasNoErrors();
    $all = Inquiry::withoutGlobalScopes()->orderBy('id')->get();

    expect($all)->toHaveCount(2)
        ->and($all->pluck('family_id')->unique())->toHaveCount(1)
        ->and($all->pluck('phone')->unique()->all())->toBe(['+971501234567'])
        ->and($all->pluck('child_gender')->all())->toBe(['female', 'male']);
});

it('shares a family for email-only siblings', function () {
    siblingPost($this, ['phone' => '', 'email' => 'p@example.test'])->assertSessionHasNoErrors();
    $all = Inquiry::withoutGlobalScopes()->get();

    expect($all)->toHaveCount(2)->and($all->pluck('family_id')->unique())->toHaveCount(1);
});

it('keeps children without a date of birth apart', function () {
    siblingPost($this, ['children' => [['child_name' => 'A'], ['child_name' => 'B']]])->assertSessionHasNoErrors();

    expect(Inquiry::withoutGlobalScopes()->count())->toBe(2);
});

it('still accepts a single top level child', function () {
    $this->post('/inquiries', ['parent_name' => 'P', 'child_name' => 'Solo', 'phone' => '0501234567', 'source' => 'walk-in'])->assertSessionHasNoErrors();

    expect(Inquiry::withoutGlobalScopes()->count())->toBe(1);
});

it('rejects another school grade and needs a contact', function () {
    $other = makeSchool('other');
    $grade = inSchool($other, fn () => Grade::first());

    siblingPost($this, ['children' => [['child_name' => 'X', 'grade_id' => $grade->id]]])->assertSessionHasErrors('children.0.grade_id');
    siblingPost($this, ['phone' => '', 'email' => ''])->assertSessionHasErrors('phone');
    expect(Inquiry::withoutGlobalScopes()->count())->toBe(0);
});

it('sends grade date of birth ranges to the form', function () {
    $cutoff = now()->addYear()->setDate((int) now()->addYear()->format('Y'), 9, 1);

    $this->get('/inquiries/new')->assertOk()->assertInertia(fn ($page) => $page
        ->where('gradeRanges.0.dob_to', $cutoff->subYears(8)->toDateString()));
});

it('refuses a user who cannot create inquiries', function () {
    $this->actingAs(staffIn($this->school, 'Academic reviewer'));

    siblingPost($this)->assertForbidden();
});
