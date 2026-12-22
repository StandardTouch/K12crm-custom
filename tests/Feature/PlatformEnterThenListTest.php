<?php

use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Facades\Hash;

it('still lists schools for a super admin after entering a school', function () {
    Tenant::clear();
    $school = makeSchool('after-enter');
    $super = new User;
    $super->forceFill(['name' => 'Platform', 'email' => 'platform-enter@standardtouch.demo', 'password' => Hash::make('secret-pass-123'), 'is_super_admin' => true])->save();

    $this->actingAs($super, 'web')->post("/platform/schools/{$school->id}/enter", ["reason" => "Ticket 123 check"])->assertRedirect();
    $this->get('/platform/schools')->assertOk();

    $this->post('/platform/exit')->assertRedirect();
    $this->get('/platform/schools')->assertOk();
});
