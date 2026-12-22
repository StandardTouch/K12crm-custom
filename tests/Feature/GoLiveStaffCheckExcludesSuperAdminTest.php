<?php

use App\Models\User;
use App\Services\GoLive;
use App\Services\StaffInvites;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Notification::fake();
    $this->alpha = makeSchool('alpha');
    $this->done = fn () => inSchool($this->alpha, fn () => collect(GoLive::checks($this->alpha))
        ->firstWhere('label', 'Staff beyond the first administrator are invited')['done']);
    $this->super = User::create(['name' => 'Root', 'email' => 'root@platform.test', 'password' => Str::random(20), 'is_super_admin' => true]);
    $this->super->allSchools()->attach($this->alpha->id);
    $this->invite = fn (string $email) => StaffInvites::invite($this->alpha, $email, null, [Role::where('school_id', $this->alpha->id)->value('id')], [], $this->super);
});

it('does not count the super admin, and counts pending invites', function () {
    $admin = staffIn($this->alpha, 'School administrator');
    expect(($this->done)())->toBeFalse();

    ($this->invite)('soon@alpha.test');
    expect(($this->done)())->toBeTrue();

    $this->actingAs($admin)->withSession(['school_id' => $this->alpha->id])->get('/settings')
        ->assertInertia(fn ($page) => $page->has('staff', 1)->where('staff.0.email', $admin->email));
});

it('does not count the first administrator\'s own pending invite as two people', function () {
    ($this->invite)('first@alpha.test');

    expect(($this->done)())->toBeFalse();
});

it('counts active staff only', function () {
    staffIn($this->alpha, 'School administrator');
    $second = staffIn($this->alpha, 'Admissions officer');
    expect(($this->done)())->toBeTrue();

    DB::table('school_user')->where('user_id', $second->id)->update(['active' => false]);
    expect(($this->done)())->toBeFalse();
});

it('names the campus screen and lets grades be marked done', function () {
    $admin = staffIn($this->alpha, 'School administrator');
    $where = inSchool($this->alpha, fn () => GoLive::checks($this->alpha)[0]['where']);
    expect($where)->toBe('Settings > Setup > Campuses');

    $this->actingAs($admin)->withSession(['school_id' => $this->alpha->id])->post('/settings/setup/grades')->assertSessionHasNoErrors();
    expect($this->alpha->fresh()->setting('setup.grades'))->toBeTrue();
});
