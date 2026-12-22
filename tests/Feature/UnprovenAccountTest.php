<?php

use App\Models\EducationGroup;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Notifications\StaffResetPasswordNotification;
use App\Services\PlatformMail;
use App\Services\StaffInvites;
use App\Support\Tenant;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Notification::fake();
    $this->demo = makeSchool('showdemo');
    $this->live = makeLiveSchool('showlive');
    $this->invite = function ($school) {
        $admin = staffIn($school, 'School administrator');
        $role = Role::where('school_id', $school->id)->where('name', 'Admissions officer')->value('id');

        return StaffInvites::invite($school, 'person@example.test', 'Person', [$role], [], $admin);
    };
    // The demo school shows the link on screen, so its staff pick the password.
    $this->acceptOnScreen = function () {
        $link = ($this->invite)($this->demo)['link'];
        $this->post($link, ['name' => 'Person', 'password' => 'demo-staff-pass', 'password_confirmation' => 'demo-staff-pass'])->assertRedirect('/login');

        return User::where('email', 'person@example.test')->sole();
    };
});

it('makes a live invite replace the password of an account made from an on-screen link', function () {
    $user = ($this->acceptOnScreen)();
    expect($user->email_unproven)->toBeTrue();

    config(['mail.default' => 'smtp']);
    $result = ($this->invite)($this->live);
    expect($result['link'])->toBeNull()->and(StaffInvites::needsPassword($result['invitation']))->toBeTrue();
    Tenant::clear();
    $inv = StaffInvitation::withoutGlobalScopes()->whereKey($result['invitation']->id)->first();
    StaffInvites::accept($inv, null, 'the-owners-password');

    $user->refresh();
    expect($user->email_unproven)->toBeFalse()
        ->and(Hash::check('the-owners-password', $user->password))->toBeTrue()
        ->and(Hash::check('demo-staff-pass', $user->password))->toBeFalse()
        ->and($user->allSchools()->whereKey($this->live->id)->exists())->toBeTrue();
});

it('does not attach an unproven account to a live group without an emailed reset', function () {
    $user = ($this->acceptOnScreen)();
    $super = User::create(['name' => 'Root', 'email' => 'root@platform.test', 'password' => Str::random(20), 'is_super_admin' => true]);
    $group = EducationGroup::create(['name' => 'Live group', 'is_demo' => false]);
    $add = fn () => $this->actingAs($super)->post("/platform/groups/{$group->id}/admins", ['name' => 'Person', 'email' => $user->email, 'confirm_existing' => 1]);

    $add()->assertSessionHasErrors('email');
    expect($group->admins()->count())->toBe(0);

    PlatformMail::save(['host' => '93.184.216.34', 'port' => 587, 'encryption' => 'tls', 'from_address' => 'a@platform.test'], $super->id);
    $add()->assertSessionHasNoErrors()->assertSessionMissing('inviteLink');
    Notification::assertSentTo($user, StaffResetPasswordNotification::class);
    expect(Hash::check('demo-staff-pass', $user->fresh()->password))->toBeFalse()->and($group->admins()->count())->toBe(1);
});

it('flags accounts that older demo invites created', function () {
    $user = ($this->acceptOnScreen)();
    $user->forceFill(['email_unproven' => false])->save();

    (require database_path('migrations/2026_12_27_100200_add_email_proof_flags.php'))->flagExisting();

    expect($user->fresh()->email_unproven)->toBeTrue();
});
