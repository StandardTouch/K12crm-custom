<?php

use Illuminate\Support\Facades\Http;

it('answers from the knowledge base without a key, and falls back when Claude fails', function () {
    $school = makeSchool('alpha');
    inSchool($school, fn () => \App\Models\KnowledgeEntry::create([
        'school_id' => $school->id, 'language' => 'en', 'topic' => 'fees', 'question' => 'What are the fees', 'answer' => 'Fees are on the fee schedule.',
    ]));

    config(['services.anthropic.key' => null]);
    $canned = inSchool($school, fn () => \App\Services\Ai::answer('What are the fees?'));
    expect($canned['mode'])->toBe('canned');

    config(['services.anthropic.key' => 'test-key']);
    Http::fake(['api.anthropic.com/*' => Http::response(['error' => 'overloaded'], 529)]);
    $fallback = inSchool($school, fn () => \App\Services\Ai::answer('What are the fees?'));
    expect($fallback['mode'])->toBe('canned');
    expect($fallback['answer'])->toBe('Fees are on the fee schedule.');
});

it('uses Claude when it answers, and sends record text only when the school allows it', function () {
    $school = makeSchool('alpha');
    $inquiry = inquiryIn($school);
    config(['services.anthropic.key' => 'test-key', 'services.anthropic.send_records' => false]);
    Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'Claude summary']]])]);

    $off = inSchool($school, fn () => \App\Services\Ai::summarise($inquiry));
    expect($off)->toStartWith('Summary of the last');
    Http::assertNothingSent();

    config(['services.anthropic.send_records' => true]);
    $on = inSchool($school, fn () => \App\Services\Ai::summarise($inquiry));
    expect($on)->toBe('Claude summary');
    Http::assertSentCount(1);
});
