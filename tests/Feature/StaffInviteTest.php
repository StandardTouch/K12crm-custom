<?php

use App\Models\Campus;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Notifications\StaffInviteNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Notification::fake();
    $this->alpha = makeSchool('alpha');
    $this->bravo = makeSchool('bravo');
    $this->admin = staffIn($this->alpha, 'School administrator');
    $this->roleId = roleId($this->alpha, 'Admissions officer');
    $this->campusId = inSchool($this->alpha, fn () => Campus::first()->id);
});

if (! function_exists('roleId')) {
    function roleId($school, string $name): int
    {
        return Role::where('school_id', $school->id)->where('name', $name)->value('id');
    }
}

function invites($school)
{
    return StaffInvitation::withoutGlobalScope('school')->where('school_id', $school->id);
}

function sendInvite($test, array $data = [], ?User $as = null)
{
    return $test->actingAs($as ?? $test->admin)->withSession(['school_id' => $test->alpha->id])
        ->post('/settings/staff/invite', $data + ['email' => 'new.person@alpha.test', 'role_ids' => [$test->roleId]]);
}

function tokenFromSession(): string
{
    return Str::afterLast(session('inviteLink'), '/');
}

it('lets a school administrator invite staff by email', function () {
    sendInvite($this, ['campus_ids' => [$this->campusId]])->assertSessionHasNoErrors();

    $inv = invites($this->alpha)->sole();
    expect($inv->roles)->toBe([$this->roleId])
        ->and($inv->campus_ids)->toBe([$this->campusId])
        ->and($inv->token_hash)->toMatch('/^[0-9a-f]{64}$/')
        ->and($inv->token_hash)->not->toBe(tokenFromSession())
        ->and($inv->expires_at->between(now()->addDays(6.9), now()->addDays(7.1)))->toBeTrue()
        ->and($this->alpha->fresh()->setting('setup.staff'))->toBeTrue();
    Notification::assertSentOnDemand(StaffInviteNotification::class);
});

it('shows no link when the mail was sent', function () {
    config(['mail.default' => 'smtp']);

    sendInvite($this)->assertSessionMissing('inviteLink');
});

it('refuses an invite without users.edit', function () {
    sendInvite($this, [], staffIn($this->alpha, 'Admissions officer'))->assertStatus(403);
    expect(invites($this->alpha)->count())->toBe(0);
});

it('refuses an email already on staff, a super admin email and another school\'s role', function () {
    staffIn($this->alpha, 'Finance officer', 'money@alpha.test');
    User::create(['name' => 'Root', 'email' => 'root@platform.test', 'password' => Str::random(20), 'is_super_admin' => true]);

    sendInvite($this, ['email' => 'money@alpha.test'])->assertSessionHasErrors('email');
    sendInvite($this, ['email' => 'root@platform.test'])->assertSessionHasErrors('email');
    sendInvite($this, ['role_ids' => [roleId($this->bravo, 'Admissions officer')]])->assertSessionHasErrors('role_ids');
    expect(invites($this->alpha)->count())->toBe(0);
});

it('does not let someone grant permissions they lack', function () {
    $custom = inSchool($this->alpha, function () {
        $role = Role::create(['name' => 'HR', 'guard_name' => 'web', 'school_id' => $this->alpha->id]);
        $role->givePermissionTo('users.view', 'users.edit', 'settings.view');

        return $role;
    });
    $hr = staffIn($this->alpha, 'HR', 'hr@alpha.test');

    sendInvite($this, ['role_ids' => [roleId($this->alpha, 'School administrator')]], $hr)->assertSessionHasErrors('role_ids');
});

it('keeps one pending row per email', function () {
    sendInvite($this);
    sendInvite($this, ['email' => 'New.Person@alpha.test']);

    expect(invites($this->alpha)->count())->toBe(1);
});

it('replaces the link on resend and stops it on revoke', function () {
    sendInvite($this);
    $old = tokenFromSession();
    $inv = invites($this->alpha)->sole();

    $this->post("/settings/staff/invites/{$inv->id}/resend")->assertSessionHasNoErrors();
    $new = tokenFromSession();
    expect($new)->not->toBe($old);

    auth()->logout();
    $this->get('/invite/'.$old)->assertInertia(fn ($page) => $page->where('invalid', true));
    $this->get('/invite/'.$new)->assertInertia(fn ($page) => $page->where('invalid', false));

    $this->actingAs($this->admin)->post("/settings/staff/invites/{$inv->id}/revoke");
    auth()->logout();
    $this->get('/invite/'.$new)->assertInertia(fn ($page) => $page->where('invalid', true));
});

it('works from the school-prefixed address too', function () {
    sendInvite($this);
    $inv = invites($this->alpha)->sole();

    $this->post("/s/alpha/settings/staff/invites/{$inv->id}/revoke")->assertRedirect();
    expect($inv->fresh()->revoked_at)->not->toBeNull();
});
