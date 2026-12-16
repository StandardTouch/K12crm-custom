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

it('sends record text only when the school turns on AI records, and uses Claude then', function () {
    $school = makeSchool('alpha');
    $inquiry = inquiryIn($school);
    config(['services.anthropic.key' => 'test-key']);
    $school->update(['settings' => ['ai' => ['enabled' => true, 'records' => false, 'coach' => false, 'provider' => 'anthropic']]]);
    Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'Claude summary']]])]);

    $off = inSchool($school, fn () => \App\Services\Ai::summarise($inquiry));
    expect($off)->toStartWith('Summary of the last');
    Http::assertNothingSent();

    $school->update(['settings' => ['ai' => ['enabled' => true, 'records' => true, 'coach' => false, 'provider' => 'anthropic']]]);
    $on = inSchool($school, fn () => \App\Services\Ai::summarise($inquiry));
    expect($on)->toBe('Claude summary');
    Http::assertSentCount(1);
});

it('keeps AI off by default for a school, whatever keys the server has', function () {
    $school = makeSchool('alpha');
    config(['services.anthropic.key' => 'test-key']);
    Http::fake();

    expect(inSchool($school, fn () => \App\Services\Ai::usingLlm()))->toBeFalse();
    expect(inSchool($school, fn () => \App\Services\Ai::complete('s', 'p')))->toBeNull();
    Http::assertNothingSent();
});

it('calls OpenRouter with the chosen model when the school picks OpenRouter', function () {
    $school = makeSchool('alpha');
    config(['services.openrouter.key' => 'or-key', 'services.openrouter.base' => 'https://openrouter.test/api/v1']);
    $school->update(['settings' => ['ai' => ['enabled' => true, 'coach' => true, 'records' => false, 'provider' => 'openrouter', 'model' => 'google/gemini-2.5-flash']]]);
    Http::fake(['openrouter.test/*' => Http::response(['choices' => [['message' => ['content' => 'Hello from OpenRouter']]]])]);

    $text = inSchool($school, fn () => \App\Services\Ai::complete('system', 'hi'));

    expect($text)->toBe('Hello from OpenRouter');
    Http::assertSent(fn ($req) => $req->url() === 'https://openrouter.test/api/v1/chat/completions'
        && $req['model'] === 'google/gemini-2.5-flash'
        && $req->hasHeader('Authorization', 'Bearer or-key'));
});

it('lets a school admin save AI settings and load demo sections, and not others', function () {
    $school = makeSchool('alpha');
    $admin = staffIn($school, 'School administrator');
    $officer = staffIn($school, 'Admissions officer');

    $this->actingAs($officer)->withSession(['school_id' => $school->id])
        ->post('/settings/ai', ['enabled' => true, 'coach' => true, 'records' => false, 'provider' => 'anthropic'])->assertForbidden();

    $this->actingAs($admin)->withSession(['school_id' => $school->id])
        ->post('/settings/ai', ['enabled' => true, 'coach' => true, 'records' => false, 'provider' => 'openrouter', 'model' => 'openai/gpt-4o-mini'])->assertRedirect();
    expect($school->fresh()->setting('ai.provider'))->toBe('openrouter');

    $this->actingAs($officer)->withSession(['school_id' => $school->id])->post('/settings/demo/load', ['sections' => ['setup']])->assertForbidden();
    $this->actingAs($admin)->withSession(['school_id' => $school->id])->post('/settings/demo/load', ['sections' => ['setup']])->assertRedirect();
    expect(\App\Models\KnowledgeEntry::withoutGlobalScopes()->where('school_id', $school->id)->count())->toBeGreaterThan(0);
});
