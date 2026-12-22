<?php

use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Notifications\PlatformTestNotification;
use App\Notifications\StaffInviteNotification;
use App\Notifications\StaffResetPasswordNotification;
use App\Services\PlatformMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

beforeEach(function () {
    Notification::fake();
    $this->super = User::create(['name' => 'Root', 'email' => 'root@platform.test', 'password' => Str::random(20), 'is_super_admin' => true]);
    // A public address literal, so no test needs DNS.
    $this->data = [
        'host' => '93.184.216.34', 'port' => 587, 'encryption' => 'tls', 'username' => 'mailer', 'password' => 'smtp-secret-value',
        'from_address' => 'noreply@platform.test', 'from_name' => 'Platform',
    ];
    $this->save = fn (array $extra = []) => $this->actingAs($this->super)->post('/platform/email', $extra + $this->data);
});

it('refuses everyone but the super admin', function () {
    $admin = staffIn(makeSchool('alpha'), 'School administrator');
    $this->actingAs($admin)->get('/platform/email')->assertForbidden();
    $this->actingAs($admin)->post('/platform/email', $this->data)->assertForbidden();
    $this->actingAs($admin)->post('/platform/email/test')->assertForbidden();
    $this->actingAs($admin)->delete('/platform/email')->assertForbidden();
    expect(PlatformMail::configured())->toBeFalse();
});

it('is blank at first and never sends the password back', function () {
    $this->actingAs($this->super)->get('/platform/email')->assertInertia(fn ($page) => $page
        ->where('configured', false)->where('settings.host', '')->where('settings.has_password', false));

    ($this->save)()->assertSessionHasNoErrors();

    $page = $this->get('/platform/email')->assertInertia(fn ($page) => $page
        ->where('configured', true)->where('settings.has_password', true)->missing('settings.password'));
    expect($page->getContent())->not->toContain('smtp-secret-value')
        ->and(DB::table('platform_settings')->where('key', PlatformMail::KEY)->value('value'))->not->toContain('smtp-secret-value')
        ->and(json_encode(PlatformAuditLog::where('action', 'smtp.update')->sole()->details))->not->toContain('smtp-secret-value');
});

it('keeps a blank password only for the same server and account', function () {
    ($this->save)();
    ($this->save)(['password' => '', 'from_name' => 'Renamed'])->assertSessionHasNoErrors();
    expect(PlatformMail::settings()['password'])->toBe('smtp-secret-value');

    ($this->save)(['password' => '', 'host' => '93.184.216.35'])->assertSessionHasErrors('password');
});

it('refuses internal hosts and unusual ports', function (string $host) {
    ($this->save)(['host' => $host])->assertSessionHasErrors('host');
})->with(['localhost', '127.0.0.1', '10.0.0.5', '192.168.1.1', '169.254.169.254', '::1', '::ffff:127.0.0.1', '127.1', 'db.internal']);

it('refuses a port that is not a mail port', function () {
    ($this->save)(['port' => 3306])->assertSessionHasErrors('port');
});

it('sends the test to the signed-in super admin once configured', function () {
    $this->actingAs($this->super)->post('/platform/email/test')->assertSessionHas('error');
    Notification::assertNothingSent();

    ($this->save)();
    $this->post('/platform/email/test')->assertSessionHas('success');
    Notification::assertSentOnDemand(PlatformTestNotification::class, fn ($n, $channels, $to) => $to->routes['mail'] === 'root@platform.test');
});

it('routes invites and staff password links through the saved server, picking up changes', function () {
    $invite = fn () => (new StaffInviteNotification('Alpha', 'https://x.test/invite/a', now(), null))->toMail(new stdClass);
    expect($invite()->mailer)->toBeNull();

    ($this->save)();
    expect($invite()->mailer)->toBe('platform_smtp')
        ->and($invite()->from)->toBe(['noreply@platform.test', 'Platform'])
        ->and((new StaffResetPasswordNotification('t'))->toMail($this->super)->mailer)->toBe('platform_smtp')
        ->and((string) Mail::mailer('platform_smtp')->getSymfonyTransport())->toContain('93.184.216.34');

    ($this->save)(['host' => '93.184.216.35', 'port' => 465, 'encryption' => 'ssl']);
    $invite();
    expect((string) Mail::mailer('platform_smtp')->getSymfonyTransport())->toContain('smtps://93.184.216.35');

    Password::sendResetLink(['email' => $this->super->email]);
    Notification::assertSentTo($this->super, StaffResetPasswordNotification::class);
});

it('can be removed again', function () {
    ($this->save)();
    $this->delete('/platform/email')->assertSessionHas('success');
    expect(PlatformMail::configured())->toBeFalse();
});
