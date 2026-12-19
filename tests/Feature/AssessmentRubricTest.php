<?php

use App\Models\Rubric;
use App\Services\Assessments;

function rubric(): Rubric
{
    return new Rubric(['name' => 'Grade 1', 'pass_percent' => 60, 'criteria' => [
        ['key' => 'academic', 'label' => 'Academic', 'max' => 10, 'weight' => 2],
        ['key' => 'social', 'label' => 'Social', 'max' => 5, 'weight' => 1],
    ]]);
}

it('scores by weight, not by a plain sum', function () {
    // academic 8/10 weight 2 = 1.6, social 5/5 weight 1 = 1.0; total 2.6 of 3 = 86.7%
    $res = Assessments::score(rubric(), ['academic' => 8, 'social' => 5]);

    expect($res['percent'])->toBe(86.7)->and($res['recommendation'])->toBe('Accept');
});

it('refuses a missing score or one above the criterion maximum', function () {
    expect(fn () => Assessments::score(rubric(), ['academic' => 8]))->toThrow(InvalidArgumentException::class, 'Missing score for social.');
    expect(fn () => Assessments::score(rubric(), ['academic' => 11, 'social' => 2]))->toThrow(InvalidArgumentException::class, 'between 0 and 10');
});

it('recommends waitlist within 10 points below the pass mark, and reject below that', function () {
    expect(Assessments::recommend(55, 60))->toBe('Waitlist')
        ->and(Assessments::recommend(49.9, 60))->toBe('Reject')
        ->and(Assessments::recommend(60, 60))->toBe('Accept');
});

it('shows the panel average per criterion and in total', function () {
    $reviews = collect([
        ['scores' => ['academic' => 8, 'social' => 4]],
        ['scores' => ['academic' => 6, 'social' => 5]],
    ]);

    $panel = Assessments::panel(rubric(), $reviews);

    expect($panel['reviewers'])->toBe(2)
        ->and($panel['criteria'])->toBe(['academic' => 7.0, 'social' => 4.5])
        ->and($panel['average_percent'])->toBeGreaterThan(70);
});
