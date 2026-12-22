<?php

use App\Models\EducationGroup;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Notifications\StaffResetPasswordNotification;
use App\Services\PlatformMail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Notification::fake();
    $this->school = makeSchool('alpha');
    $this->school->update(['is_demo' => false]);
    $this->admin = staffIn($this->school, 'School administrator');
    $this->roleId = Role::where('school_id', $this->school->id)->where('name', 'Admissions officer')->value('id');
    $this->invite = fn () => $this->actingAs($this->admin)->withSession(['school_id' => $this->school->id])
        ->post('/settings/staff/invite', ['email' => 'new@alpha.test', 'role_ids' => [$this->roleId]]);
    $this->row = fn () => StaffInvitation::withoutGlobalScope('school')->sole();
    // No token anywhere in what goes back to the browser.
    $this->clean = fn () => expect(json_encode(session()->all()))->not->toContain('invite\/')->not->toContain('reset-password');
});

it('never gives a live school the invite link', function () {
    ($this->invite)()->assertSessionMissing('inviteLink')->assertSessionHas('error', __('staff.inviteNoMail', ['email' => 'new@alpha.test']));
    ($this->clean)();

    $hash = ($this->row)()->token_hash;
    $this->post('/settings/staff/invites/'.($this->row)()->id.'/resend')->assertSessionMissing('inviteLink')->assertSessionHas('error');
    expect(($this->row)()->token_hash)->toBe($hash);

    $this->get('/settings/staff')->assertInertia(fn ($page) => $page->where('emailPending', true)->where('flash.inviteLink', null));
});

it('resends once platform email is set up', function () {
    ($this->invite)();
    $hash = ($this->row)()->token_hash;
    PlatformMail::save(['host' => '93.184.216.34', 'port' => 587, 'encryption' => 'tls', 'from_address' => 'a@platform.test'], $this->admin->id);

    $this->post('/settings/staff/invites/'.($this->row)()->id.'/resend')->assertSessionMissing('inviteLink')->assertSessionHas('success');
    expect(($this->row)()->token_hash)->not->toBe($hash);
});

it('says configuration pending instead of sending a password link', function () {
    $officer = staffIn($this->school, 'Admissions officer', 'o@alpha.test');

    $this->actingAs($this->admin)->withSession(['school_id' => $this->school->id])
        ->post("/settings/staff/{$officer->id}/password-reset")->assertSessionHas('error', __('staff.resetNoMail'));
    Notification::assertNotSentTo($officer, StaffResetPasswordNotification::class);
});

it('gives the super admin no link for a live school or group either', function () {
    $super = User::create(['name' => 'Root', 'email' => 'root@platform.test', 'password' => Str::random(20), 'is_super_admin' => true]);
    ($this->invite)();
    $inv = ($this->row)();

    $this->actingAs($super)->post("/platform/schools/{$this->school->id}/invites/{$inv->id}/resend")
        ->assertSessionMissing('inviteLink')->assertSessionHas('error');

    $group = EducationGroup::create(['name' => 'Live group', 'is_demo' => false]);
    $this->post("/platform/groups/{$group->id}/admins", ['name' => 'Boss', 'email' => 'boss@live.test'])
        ->assertSessionMissing('inviteLink')->assertSessionHas('error');
    ($this->clean)();
});
