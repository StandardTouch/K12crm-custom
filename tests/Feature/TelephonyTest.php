<?php

use App\Models\Call;
use App\Models\IntegrationSetting;
use App\Models\Inquiry;
use App\Models\Task;
use App\Support\Tenant;

it('refuses a call event without the shared secret', function () {
    $school = makeSchool('tel-sec');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'telephony', 'driver' => 'ziwo', 'config' => ['secret' => 'tel-1']]);

    $this->post('/s/tel-sec/hooks/telephony', ['call_id' => 'c1', 'from' => '+966501000099', 'event' => 'missed'], ['X-Telephony-Secret' => 'wrong'])->assertForbidden();
    expect(Call::count())->toBe(0);
});

it('turns one missed call from a stranger into one silent lead and one callback task', function () {
    $school = makeSchool('tel-miss');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'telephony', 'driver' => 'ziwo', 'config' => ['secret' => 'tel-2']]);
    $headers = ['X-Telephony-Secret' => 'tel-2'];

    $this->post('/s/tel-miss/hooks/telephony', ['call_id' => 'c9', 'from' => '+966501000099', 'event' => 'missed'], $headers)->assertOk();
    $this->post('/s/tel-miss/hooks/telephony', ['call_id' => 'c9', 'from' => '+966501000099', 'event' => 'ended', 'duration_s' => 0], $headers)->assertOk();

    expect(Call::where('provider_call_id', 'c9')->count())->toBe(1)
        ->and(Inquiry::where('source', 'phone-call')->count())->toBe(1)
        ->and(Task::where('title', 'Call back missed call')->count())->toBe(1);
});

it('writes a short summary when an answered call ends on a known lead', function () {
    $school = makeSchool('tel-sum');
    Tenant::set($school);
    IntegrationSetting::create(['service' => 'telephony', 'driver' => 'ziwo', 'config' => ['secret' => 'tel-3']]);
    $inquiry = inquiryIn($school, ['phone' => '+966501000077', 'parent_name' => 'Huda']);
    $headers = ['X-Telephony-Secret' => 'tel-3'];

    $this->post('/s/tel-sum/hooks/telephony', ['call_id' => 'c20', 'from' => '+966501000077', 'event' => 'answered'], $headers)->assertOk();
    $this->post('/s/tel-sum/hooks/telephony', ['call_id' => 'c20', 'from' => '+966501000077', 'event' => 'ended', 'duration_s' => 125], $headers)->assertOk();

    $call = Call::where('provider_call_id', 'c20')->first();
    expect($call->subject_id)->toBe($inquiry->id)
        ->and($call->summary)->toContain('Huda')->toContain('2 min 5 s')->toContain('follow-up');
});
