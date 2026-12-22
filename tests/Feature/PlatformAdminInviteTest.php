<?php

use App\Models\EducationGroup;
use App\Models\PlatformAuditLog;
use App\Models\School;
use App\Models\StaffInvitation;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Notification::fake();
    Queue::fake();
    $this->super = User::create(['name' => 'Root', 'email' => 'root@platform.test', 'password' => Str::random(20), 'is_super_admin' => true]);
    $group = EducationGroup::create(['name' => 'Chosen group', 'is_demo' => false]);
    $this->create = fn (string $email) => $this->actingAs($this->super)->post('/platform/schools', [
        'name' => 'New Test School', 'education_group_id' => $group->id, 'country_choice' => 'SA', 'city' => 'Riyadh',
        'admin_name' => 'First Admin', 'admin_email' => $email,
    ]);
    $this->invite = fn () => StaffInvitation::withoutGlobalScope('school')->latest('id')->firstOrFail();
});

it('invites the first administrator and creates no account or password', function () {
    ($this->create)('first@new.test')->assertRedirect('/platform/schools')->assertSessionMissing('inviteLink');

    $school = School::where('name', 'New Test School')->sole();
    $role = Role::where('school_id', $school->id)->where('name', 'School administrator')->value('id');
    expect(($this->invite)()->roles)->toBe([$role])
        ->and(($this->invite)()->school_id)->toBe($school->id)
        ->and(User::where('email', 'first@new.test')->exists())->toBeFalse()
        ->and(session('success'))->not->toContain('password')
        ->and($school->setting('setup.staff'))->toBeNull();

    $this->get('/platform/schools')->assertInertia(fn ($page) => $page->where('schools.0.admin_invite.status', 'pending'));
});

it('refuses a super admin email before creating anything', function () {
    ($this->create)('root@platform.test')->assertSessionHasErrors('admin_email');

    expect(School::where('name', 'New Test School')->exists())->toBeFalse();
});

it('resends the invite and logs it, for the super admin only', function () {
    config(['mail.default' => 'smtp']); // a live school's link is only replaced when it can be emailed
    ($this->create)('first@new.test');
    $inv = ($this->invite)();
    $hash = $inv->token_hash;
    $url = "/platform/schools/{$inv->school_id}/invites/{$inv->id}/resend";
    $other = makeSchool('other');

    $this->post($url)->assertRedirect();
    expect($inv->fresh()->token_hash)->not->toBe($hash)
        ->and(PlatformAuditLog::where('action', 'invite.resend')->exists())->toBeTrue();

    $this->post("/platform/schools/{$other->id}/invites/{$inv->id}/resend")->assertNotFound();
    $this->actingAs(staffIn($other, 'School administrator'))->post($url)->assertStatus(403);

    $inv->update(['accepted_at' => now()]);
    $this->actingAs($this->super)->post($url)->assertNotFound();
});
