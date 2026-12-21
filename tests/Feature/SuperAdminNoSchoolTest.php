<?php

use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Facades\Hash;

it('lets a super admin with no school in context open the dashboard', function () {
    Tenant::clear();
    $super = new User;
    $super->forceFill([
        'name' => 'Platform Admin', 'email' => 'platform-test@standardtouch.demo',
        'password' => Hash::make('secret-pass-123'), 'is_super_admin' => true,
    ])->save();

    $this->actingAs($super, 'web')->get('/')->assertOk();
});
