<?php

use App\Models\Guardian;
use App\Models\Message;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    RateLimiter::clear('parent-reset|parent-recover@example.test|127.0.0.1');
    $this->school = makeSchool('recover');
    Tenant::set($this->school);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    [$this->family, $this->guardian] = familyIn($this->school, 'Recover');
    $this->guardian->update(['email' => 'parent-recover@example.test', 'password' => Hash::make('old-pass-1')]);
    Tenant::clear();
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(null);
});

/** Requests a reset and returns the token from the emailed link. */
function requestReset($test, string $email = 'parent-recover@example.test'): string
{
    $test->post('/parent/forgot', ['email' => $email])->assertSessionHas('status');
    $body = Message::withoutGlobalScopes()->where('to_address', 'parent-recover@example.test')->latest('id')->value('body');
    preg_match('#/parent/s/[a-z0-9-]+/reset/([A-Za-z0-9]{64})#', (string) $body, $m);

    return $m[1] ?? '';
}

it('gives the same reply whether or not the email is registered, and only mails a real account', function () {
    $this->post('/parent/forgot', ['email' => 'nobody@example.test'])->assertSessionHas('status');
    expect(DB::table('password_reset_tokens')->where('email', 'like', 'parent:%')->count())->toBe(0);

    $this->post('/parent/forgot', ['email' => 'parent-recover@example.test'])->assertSessionHas('status');
    expect(DB::table('password_reset_tokens')->where('email', 'parent:'.$this->school->id.':parent-recover@example.test')->exists())->toBeTrue();
});

it('resets the password with the emailed link, and the link works once', function () {
    $token = requestReset($this);
    expect($token)->toHaveLength(64);

    $this->post('/parent/s/recover/reset', [
        'token' => $token, 'email' => 'parent-recover@example.test', 'password' => 'new-pass-22', 'password_confirmation' => 'new-pass-22',
    ])->assertRedirect('/parent/login');

    expect(Hash::check('new-pass-22', Guardian::withoutGlobalScopes()->where('email', 'parent-recover@example.test')->value('password')))->toBeTrue();

    $this->post('/parent/s/recover/reset', [
        'token' => $token, 'email' => 'parent-recover@example.test', 'password' => 'third-pass-3', 'password_confirmation' => 'third-pass-3',
    ])->assertSessionHasErrors('token');
});

it('refuses an expired link and a wrong token', function () {
    $token = requestReset($this);
    DB::table('password_reset_tokens')->where('email', 'parent:'.$this->school->id.':parent-recover@example.test')->update(['created_at' => now()->subMinutes(61)]);

    $this->post('/parent/s/recover/reset', [
        'token' => $token, 'email' => 'parent-recover@example.test', 'password' => 'new-pass-22', 'password_confirmation' => 'new-pass-22',
    ])->assertSessionHasErrors('token');

    requestReset($this);
    $this->post('/parent/s/recover/reset', [
        'token' => str_repeat('z', 64), 'email' => 'parent-recover@example.test', 'password' => 'new-pass-22', 'password_confirmation' => 'new-pass-22',
    ])->assertSessionHasErrors('token');
});

it('throttles repeated requests without sending more mail', function () {
    for ($i = 0; $i < 5; $i++) {
        $this->post('/parent/forgot', ['email' => 'parent-recover@example.test'])->assertSessionHas('status');
    }

    expect(Message::withoutGlobalScopes()->where('to_address', 'parent-recover@example.test')->count())->toBe(3);
    RateLimiter::clear('parent-reset|parent-recover@example.test|127.0.0.1');
});

it('signs in with the new password', function () {
    $token = requestReset($this);
    $this->post('/parent/s/recover/reset', [
        'token' => $token, 'email' => 'parent-recover@example.test', 'password' => 'new-pass-22', 'password_confirmation' => 'new-pass-22',
    ]);

    $this->post('/parent/login', ['email' => 'parent-recover@example.test', 'password' => 'new-pass-22'])->assertRedirect();
    $this->assertAuthenticated('parent');
});
