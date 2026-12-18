<?php

use App\Models\ScoreRule;
use App\Services\Inquiries;
use App\Support\Tenant;

it('keeps the old scores when a school has no rules', function () {
    $school = makeSchool('score-default');
    Tenant::set($school);

    // base 20 + website 10 + phone 10 + email 5 + grade 10 = 55
    expect(Inquiries::score(['phone' => '+9715', 'email' => 'a@b.test', 'grade_id' => 1], 'website'))->toBe(55)
        ->and(Inquiries::score([], 'other'))->toBe(20);
});

it('uses the school rules when they exist, and clamps to 0..100', function () {
    $school = makeSchool('score-custom');
    Tenant::set($school);
    ScoreRule::create(['label' => 'Base', 'condition' => 'always', 'points' => 30, 'is_active' => true]);
    ScoreRule::create(['label' => 'Referral', 'condition' => 'source', 'value' => 'referral', 'points' => 60, 'is_active' => true]);
    ScoreRule::create(['label' => 'Old lead', 'condition' => 'source', 'value' => 'website', 'points' => -50, 'is_active' => false]);

    expect(Inquiries::score([], 'Referral'))->toBe(90)
        ->and(Inquiries::score([], 'website'))->toBe(30);
});

it('keeps one school\'s rules out of another school', function () {
    $a = makeSchool('score-a');
    $b = makeSchool('score-b');
    inSchool($a, fn () => ScoreRule::create(['label' => 'Boost', 'condition' => 'always', 'points' => 50, 'is_active' => true]));

    Tenant::set($b);
    expect(Inquiries::score([], 'other'))->toBe(20);
});
