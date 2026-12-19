<?php

use App\Models\Appointment;
use App\Models\Call;
use App\Models\Campus;
use App\Models\IntegrationSetting;
use App\Models\Inquiry;
use App\Support\Tenant;
use Carbon\Carbon;

beforeEach(function () {
    $this->school = makeSchool('voice');
    $this->admin = staffIn($this->school, 'School administrator', 'admin@voice.test');
    $this->finance = staffIn($this->school, 'Finance officer', 'fin@voice.test');
    $this->session = ['school_id' => $this->school->id];
    $this->base = '/s/'.$this->school->slug;
    Tenant::set($this->school);
    IntegrationSetting::create(['service' => 'voice_agent', 'driver' => 'vapi', 'config' => ['api_key' => 'k', 'webhook_secret' => 'va-secret']]);
    $this->campus = Campus::first();
    Tenant::clear();
});

afterEach(fn () => Carbon::setTestNow());

function assistantCall(string $type, array $message = []): array
{
    return ['message' => array_merge(['type' => $type, 'call' => ['id' => 'call-1', 'customer' => ['number' => '+971 50 555 0101']]], $message)];
}

function bookingArgs(array $extra = []): array
{
    return array_merge(['date' => '2027-01-20', 'time' => '10:00', 'child_name' => 'Noor', 'parent_name' => 'Hadi', 'language' => 'en'], $extra);
}

it('is off until the provider is set, and refuses messages without the secret', function () {
    Tenant::set($this->school);
    IntegrationSetting::where('service', 'voice_agent')->first()->update(['driver' => 'null']);
    Tenant::clear();
    $this->postJson($this->base.'/hooks/voice-agent', assistantCall('end-of-call-report'), ['x-vapi-secret' => 'va-secret'])->assertNotFound();

    Tenant::set($this->school);
    IntegrationSetting::where('service', 'voice_agent')->first()->update(['driver' => 'vapi']);
    Tenant::clear();
    $this->postJson($this->base.'/hooks/voice-agent', assistantCall('end-of-call-report'), ['x-vapi-secret' => 'wrong'])->assertForbidden();
});

it('books a tour for a caller from a tool call and returns the result the assistant reads out', function () {
    $body = assistantCall('tool-calls', ['toolCalls' => [[
        'id' => 'tc-1', 'type' => 'function', 'function' => ['name' => 'book_tour', 'arguments' => bookingArgs()],
    ]]]);
    $response = $this->postJson($this->base.'/hooks/voice-agent', $body, ['x-vapi-secret' => 'va-secret'])->assertOk();

    expect($response->json('results.0.toolCallId'))->toBe('tc-1')
        ->and($response->json('results.0.result'))->toContain('Reference');

    Tenant::set($this->school);
    $appt = Appointment::where('type', 'tour')->firstOrFail();
    expect($appt->starts_at->format('Y-m-d H:i'))->toBe('2027-01-20 10:00')
        ->and(Inquiry::where('phone', '+971505550101')->count())->toBe(1)
        ->and(Call::where('provider_call_id', 'call-1')->value('outcome'))->toBe('Tour Booked');
    Tenant::clear();
});

it('says a slot is taken when another tour is already there, and asks for a time when none is given', function () {
    Tenant::set($this->school);
    Appointment::create(['type' => 'tour', 'campus_id' => $this->campus->id, 'title' => 'Earlier', 'starts_at' => Carbon::parse('2027-01-20 10:00', 'Asia/Dubai'), 'ends_at' => Carbon::parse('2027-01-20 10:30', 'Asia/Dubai'), 'status' => 'Booked']);
    Tenant::clear();

    $clash = $this->postJson($this->base.'/hooks/voice-agent', assistantCall('tool-calls', ['toolCalls' => [[
        'id' => 'tc-2', 'function' => ['name' => 'book_tour', 'arguments' => json_encode(bookingArgs(['time' => '10:15']))],
    ]]]), ['x-vapi-secret' => 'va-secret']);
    expect($clash->json('results.0.result'))->toContain('already taken');

    $nothing = $this->postJson($this->base.'/hooks/voice-agent', assistantCall('tool-calls', ['toolCalls' => [[
        'id' => 'tc-3', 'function' => ['name' => 'book_tour', 'arguments' => bookingArgs(['time' => ''])],
    ]]]), ['x-vapi-secret' => 'va-secret']);
    expect($nothing->json('results.0.result'))->toContain('date and a time');
});

it('keeps the transcript and summary of a call that was not booked', function () {
    $body = assistantCall('end-of-call-report', [
        'artifact' => ['transcript' => 'AI: How can I help? Caller: What are the fees?'],
        'summary' => 'Caller asked about fees. Sent to the fee office.',
    ]);
    $this->postJson($this->base.'/hooks/voice-agent', $body, ['x-vapi-secret' => 'va-secret'])->assertOk();

    Tenant::set($this->school);
    $call = Call::where('provider_call_id', 'call-1')->firstOrFail();
    expect($call->handled_by_ai)->toBeTrue()
        ->and($call->outcome)->toBe('Answered by AI')
        ->and($call->transcript)->toContain('What are the fees?')
        ->and($call->summary)->toContain('fees');
    Tenant::clear();
});

it('lets only admins change the assistant settings', function () {
    $this->actingAs($this->finance)->withSession($this->session)
        ->post($this->base.'/voice-agent', ['driver' => 'null'])->assertForbidden();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post($this->base.'/voice-agent', ['driver' => 'vapi', 'api_key' => 'new-key', 'assistant_id' => 'asst-1'])->assertRedirect();

    Tenant::set($this->school);
    $setting = IntegrationSetting::where('service', 'voice_agent')->firstOrFail();
    expect($setting->driver)->toBe('vapi')
        ->and($setting->config['api_key'])->toBe('new-key')
        ->and($setting->config['webhook_secret'])->toBe('va-secret');
    Tenant::clear();
});
