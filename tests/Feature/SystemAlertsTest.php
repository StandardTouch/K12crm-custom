<?php

use App\Models\FailureEvent;
use App\Models\School;
use App\Models\SystemAlert;
use App\Models\User;
use App\Services\Alerts\AlertCheck;
use App\Services\Alerts\FailureLog;
use App\Services\Channels\FakeChannel;
use App\Services\Messaging;
use App\Support\Tenant;
use Illuminate\Support\Facades\Notification;

function alertSchool(): School
{
    $group = \App\Models\EducationGroup::create(['name' => 'Alert group', 'is_demo' => false]);
    $creator = User::create(['name' => 'Maker', 'email' => 'maker-'.uniqid().'@standardtouch.test', 'password' => bcrypt('x')]);

    return \App\Services\SchoolSetup::create([
        'name' => 'Alert School', 'country' => 'AE', 'city' => 'Dubai', 'crm_enabled' => true, 'sis_enabled' => false, 'demo_sections' => [],
    ], $group, $creator);
}

it('opens one email alert after three failures in an hour and tells the super admin', function () {
    Notification::fake();
    $school = alertSchool();
    $super = User::create(['name' => 'Op', 'email' => 'op-alert@standardtouch.test', 'password' => bcrypt('x'), 'is_super_admin' => true]);

    foreach (range(1, 3) as $i) {
        FailureLog::record('email', 'smtp_failed', 'provider_error', [], $school->id);
    }
    AlertCheck::run();
    AlertCheck::run(); // a second run must not open a duplicate

    expect(SystemAlert::where('school_id', $school->id)->where('type', 'email_failing')->where('status', 'open')->count())->toBe(1);
    Notification::assertSentTo($super, \App\Notifications\SystemAlertNotification::class);
});

it('does not alert on two failures', function () {
    $school = alertSchool();
    FailureLog::record('sms', 'bad', 'provider_error', [], $school->id);
    FailureLog::record('sms', 'bad', 'provider_error', [], $school->id);
    AlertCheck::run();

    expect(SystemAlert::where('school_id', $school->id)->where('type', 'sms_failing')->count())->toBe(0);
});

it('closes an alert after two quiet hours', function () {
    $school = alertSchool();
    SystemAlert::create(['school_id' => $school->id, 'type' => 'whatsapp_failing', 'status' => 'open', 'opened_at' => now()->subHours(5)]);
    FailureLog::record('whatsapp', 'bad', 'provider_error', [], $school->id);
    FailureEvent::where('school_id', $school->id)->update(['created_at' => now()->subHours(3)]);

    AlertCheck::run();

    expect(SystemAlert::where('school_id', $school->id)->where('type', 'whatsapp_failing')->value('status'))->toBe('closed');
});

it('opens an AI alert on a no-credit answer', function () {
    $school = alertSchool();
    FailureLog::record('ai', 'HTTP 402', FailureLog::aiReason(402, ''), [], $school->id);

    AlertCheck::run();

    expect(SystemAlert::where('school_id', $school->id)->where('type', 'ai_credit_low')->where('status', 'open')->exists())->toBeTrue();
});

it('maps provider statuses to reasons', function () {
    expect(FailureLog::aiReason(401))->toBe('bad_key')
        ->and(FailureLog::aiReason(429))->toBe('rate_limited')
        ->and(FailureLog::aiReason(503))->toBe('provider_down')
        ->and(FailureLog::aiReason(400, 'insufficient credits'))->toBe('no_credit');
});

it('does not flag a school that has never been signed into', function () {
    $school = alertSchool();
    $staff = User::create(['name' => 'New', 'email' => 'new-staff@standardtouch.test', 'password' => bcrypt('x'), 'last_login_at' => null]);
    $school->users()->attach($staff->id);

    AlertCheck::run();

    expect(SystemAlert::where('school_id', $school->id)->where('type', 'school_idle')->exists())->toBeFalse();
});

it('flags a school whose staff have gone quiet for seven days, to the super admin only', function () {
    $school = alertSchool();
    $staff = User::create(['name' => 'Quiet', 'email' => 'quiet-staff@standardtouch.test', 'password' => bcrypt('x'), 'last_login_at' => now()->subDays(8)]);
    $school->users()->attach($staff->id);

    AlertCheck::run();

    expect(SystemAlert::where('school_id', $school->id)->where('type', 'school_idle')->where('status', 'open')->exists())->toBeTrue();
});

it('does not flag idle after four days', function () {
    $school = alertSchool();
    $staff = User::create(['name' => 'Recent', 'email' => 'recent-staff-'.uniqid().'@standardtouch.test', 'password' => bcrypt('x'), 'last_login_at' => now()->subDays(4)]);
    $school->users()->attach($staff->id);

    AlertCheck::run();

    expect(SystemAlert::where('school_id', $school->id)->where('type', 'school_idle')->exists())->toBeFalse();
});

it('sends a failing parent email through the mailbox driver', function () {
    $school = alertSchool();
    Tenant::set($school);
    \App\Models\IntegrationSetting::updateOrCreate(
        ['school_id' => $school->id, 'service' => 'email'],
        ['driver' => 'smtp', 'config' => ['host' => 'bad.invalid', 'port' => 25, 'from' => 'a@b.test']],
    );

    $message = Messaging::send('email', null, 'parent@example.test', 'Hi', 'Body');

    expect($message->fresh()->status)->toBe('Failed');
    expect(FailureEvent::where('school_id', $school->id)->where('kind', 'email')->exists())->toBeTrue();
});
