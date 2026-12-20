<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('does nothing when SUPER_ADMIN_PASSWORD is not set', function () {
    config(['app.super_admin_password' => null]);

    $this->artisan('platform:ensure-super-admin')->assertSuccessful();

    expect(User::withoutGlobalScopes()->where('email', 'super@standardtouch.demo')->exists())->toBeFalse();
});

it('creates the super admin from the env password, then keeps it in step with the env', function () {
    config(['app.super_admin_password' => 'first-pass', 'app.super_admin_email' => 'super@standardtouch.demo']);

    $this->artisan('platform:ensure-super-admin')->assertSuccessful();
    $user = User::withoutGlobalScopes()->where('email', 'super@standardtouch.demo')->firstOrFail();
    expect($user->is_super_admin)->toBeTrue()
        ->and(Hash::check('first-pass', $user->password))->toBeTrue();

    config(['app.super_admin_password' => 'second-pass']);
    $this->artisan('platform:ensure-super-admin')->assertSuccessful();
    expect(Hash::check('second-pass', $user->fresh()->password))->toBeTrue();
});
