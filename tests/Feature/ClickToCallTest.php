<?php

use App\Models\Application;
use App\Models\Call;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\IntegrationSetting;
use App\Models\Activity;
use App\Support\Tenant;
use App\Services\Telephony;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->school = makeSchool('dialer');
    $this->other = makeSchool('dialer-other');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->reviewer = staffIn($this->school, 'Academic reviewer', 'rev@dialer.test');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    [$this->family, , $student] = familyIn($this->school, 'Dial');
    $this->family->update(['primary_phone' => '0501112233']);
    $this->application = Application::create([
        'ref_no' => 'APP-D-1', 'student_id' => $student->id, 'family_id' => $this->family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Applied',
    ]);
    Tenant::clear();
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(null);
});

it('dials with the fake driver, records an outbound call on the application timeline', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/calls/dial', ['subject_type' => 'application', 'subject_id' => $this->application->id])
        ->assertRedirect();

    Tenant::set($this->school);
    $call = Call::first();
    expect($call->direction)->toBe('out')
        ->and($call->outcome)->toBe('Dialed')
        ->and($call->provider_call_id)->toStartWith('fake-')
        ->and($call->subject_id)->toBe($this->application->id);
    expect(Activity::where('body', 'like', 'Called %501112233')->exists())->toBeTrue();
    Tenant::clear();
});

it('needs calls.dial to place a call', function () {
    $this->actingAs($this->reviewer)->withSession($this->session)
        ->post('/calls/dial', ['subject_type' => 'application', 'subject_id' => $this->application->id])
        ->assertForbidden();
});

it('refuses a record with no phone number, and an invalid number', function () {
    Tenant::set($this->school);
    $this->family->update(['primary_phone' => null]);
    Tenant::clear();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/calls/dial', ['subject_type' => 'application', 'subject_id' => $this->application->id])
        ->assertStatus(422);

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/calls/dial', ['subject_type' => 'application', 'subject_id' => $this->application->id, 'number' => 'abc'])
        ->assertStatus(422);
});

it('stores the recording link from the provider and streams it only to listeners', function () {
    Tenant::set($this->school);
    $call = Call::create(['from_number' => '+971501112233', 'direction' => 'in', 'outcome' => 'Answered', 'provider_call_id' => 'rec-1']);
    Telephony::recording('rec-1', 'https://recordings.example.test/rec-1.mp3');
    expect($call->fresh()->recording_path)->toBe('https://recordings.example.test/rec-1.mp3');
    Tenant::clear();

    Http::fake(['recordings.example.test/*' => Http::response('AUDIO', 200, ['Content-Type' => 'audio/mpeg'])]);

    $this->actingAs($this->reviewer)->withSession($this->session)
        ->get('/calls/'.$call->id.'/recording')->assertForbidden();

    $this->actingAs($this->admin)->withSession($this->session)
        ->get('/calls/'.$call->id.'/recording')->assertOk()->assertHeader('Content-Type', 'audio/mpeg');

    Tenant::set($this->school);
    expect(Activity::where('type', 'recording')->exists())->toBeTrue();
    Tenant::clear();
});

it('uses the ZIWO driver when it is connected and the agent has an extension', function () {
    Tenant::set($this->school);
    IntegrationSetting::create(['service' => 'telephony', 'driver' => 'ziwo', 'config' => ['base_url' => 'https://ziwo.example.test', 'api_key' => 'k', 'secret' => 's']]);
    Tenant::clear();

    Http::fake(['ziwo.example.test/*' => Http::response(['call_id' => 'z-123'], 200)]);

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/calls/dial', ['subject_type' => 'application', 'subject_id' => $this->application->id])
        ->assertStatus(422);

    $this->admin->update(['telephony_agent' => 'ext-101']);
    $this->actingAs($this->admin->fresh())->withSession($this->session)
        ->post('/calls/dial', ['subject_type' => 'application', 'subject_id' => $this->application->id])
        ->assertRedirect();

    Tenant::set($this->school);
    expect(Call::where('provider_call_id', 'z-123')->exists())->toBeTrue();
    Tenant::clear();
});
