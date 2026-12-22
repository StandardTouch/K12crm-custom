<?php

use App\Jobs\ProvisionHermesProfile;
use App\Models\AiAction;
use App\Models\HermesProfile;
use App\Support\Tenant;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

// AI is off by default. Summary, draft, translate, form-draft and Hermes need the school's switch.

function aiSwitchOn(App\Models\School $school, array $extra = []): void
{
    $school->update(['settings' => array_replace($school->settings ?? [], ['ai' => array_replace(['enabled' => true, 'provider' => 'anthropic', 'features' => []], $extra)])]);
}

it('refuses the AI endpoints while the school AI switch is off', function () {
    $school = makeSchool('ai-off');
    $manager = staffIn($school, 'Admissions manager', 'ai-off@ai-off.test');
    $inquiry = inquiryIn($school);

    $this->actingAs($manager)->withSession(['school_id' => $school->id])
        ->postJson('/ai/summary', ['type' => 'inquiry', 'id' => $inquiry->id])->assertForbidden();
    $this->actingAs($manager)->withSession(['school_id' => $school->id])
        ->postJson('/ai/draft-reply', ['inquiry_id' => $inquiry->id])->assertForbidden();
    $this->actingAs($manager)->withSession(['school_id' => $school->id])
        ->postJson('/ai/translate', ['text' => 'x', 'to' => 'ar'])->assertForbidden();
    $this->actingAs($manager)->withSession(['school_id' => $school->id])
        ->postJson('/ai/draft-form', ['request' => 'x', 'audience' => array_key_first(App\Http\Controllers\FormController::AUDIENCES)])->assertForbidden();
});

it('keeps the staff knowledge-base assistant in canned mode', function () {
    $school = makeSchool('ai-canned');
    $manager = staffIn($school, 'Admissions manager', 'ai-canned@ai-canned.test');

    $this->actingAs($manager)->withSession(['school_id' => $school->id])
        ->postJson('/ai/ask', ['question' => 'fees?'])->assertOk()->assertJsonPath('llm', false);
});

it('refuses creating a form from AI while AI is off', function () {
    $school = makeSchool('ai-form');
    $manager = staffIn($school, 'Admissions manager', 'ai-form@ai-form.test');

    $this->actingAs($manager)->withSession(['school_id' => $school->id])
        ->post('/forms', ['audience' => array_key_first(App\Http\Controllers\FormController::AUDIENCES), 'name' => 'X', 'from' => 'ai'])
        ->assertForbidden();
});

it('answers the AI endpoints once the switch is on', function () {
    Http::fake();
    $school = makeSchool('ai-on');
    aiSwitchOn($school);
    $manager = staffIn($school, 'Admissions manager', 'ai-on@ai-on.test');

    $this->actingAs($manager)->withSession(['school_id' => $school->id])
        ->postJson('/ai/translate', ['text' => 'Hello', 'to' => 'ar'])->assertOk();
});

it('shares ai.enabled as false by default', function () {
    $school = makeSchool('ai-prop');
    $manager = staffIn($school, 'Admissions manager', 'ai-prop@ai-prop.test');
    $inquiry = inquiryIn($school);

    $this->actingAs($manager)->withSession(['school_id' => $school->id])
        ->get('/inquiries/'.$inquiry->id)
        ->assertInertia(fn ($page) => $page->where('ai.enabled', false));
});

it('queues Hermes on the first AI switch-on only, and records who turned it on', function () {
    Queue::fake();
    $school = makeSchool('ai-hermes-on');
    $admin = staffIn($school, 'School administrator', 'ai-hermes-on@ai-hermes-on.test');

    $this->actingAs($admin)->withSession(['school_id' => $school->id])
        ->post('/settings/ai', ['enabled' => true, 'provider' => 'anthropic']);
    $this->actingAs($admin)->withSession(['school_id' => $school->id])
        ->post('/settings/ai', ['enabled' => true, 'provider' => 'anthropic']);

    Queue::assertPushed(ProvisionHermesProfile::class, 1);
    expect($school->fresh()->setting('ai.enabled_by'))->toBe($admin->id);
});

it('does nothing for Hermes while AI is off', function () {
    Http::fake();
    $school = makeSchool('ai-hermes-off');

    (new ProvisionHermesProfile($school->id))->handle();

    Http::assertNothingSent();
    Tenant::set($school);
    expect(HermesProfile::count())->toBe(0);
    Tenant::clear();
});

it('applies the default spend cap when none is set, and an explicit 0 turns it off', function () {
    config(['services.ai.default_spend_cap_usd' => 1]);
    $school = makeSchool('ai-cap');
    Tenant::set($school);
    AiAction::create(['school_id' => $school->id, 'mode' => 'assistant', 'purpose' => 'test', 'status' => 'ok', 'cost' => 2, 'created_at' => now()]);
    Tenant::clear();

    expect(App\Services\Ai::spendCapReached($school->fresh()))->toBeTrue();

    $school->update(['settings' => array_replace_recursive($school->settings ?? [], ['ai' => ['spend_cap_usd' => 0]])]);
    expect(App\Services\Ai::spendCapReached($school->fresh()))->toBeFalse();
});

it('keeps the default cap when the spend form is saved empty', function () {
    $school = makeSchool('ai-empty-cap');
    $admin = staffIn($school, 'School administrator', 'ai-empty-cap@ai-empty-cap.test');

    $this->actingAs($admin)->withSession(['school_id' => $school->id])
        ->post('/settings/ai/spend', ['spend_cap_usd' => null]);

    expect($school->fresh()->setting('ai.spend_cap_usd'))->toBeNull();
});
