<?php

use App\Models\Activity;
use App\Services\Assignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->alpha = makeSchool('alpha');
    $this->bravo = makeSchool('bravo');
    $this->admin = staffIn($this->alpha, 'School administrator');
    $this->officer = staffIn($this->alpha, 'Admissions officer');
    $this->post_ = fn (string $action, array $data = []) => $this->actingAs($this->admin)->withSession(['school_id' => $this->alpha->id])
        ->post("/settings/staff/{$this->officer->id}/{$action}", $data);
    $this->row = fn () => DB::table('school_user')->where('school_id', $this->alpha->id)->where('user_id', $this->officer->id)->first();
});

it('turns access off with history, and back on', function () {
    ($this->post_)('deactivate', ['reason' => 'Left the school'])->assertSessionHasNoErrors();

    $row = ($this->row)();
    expect((bool) $row->active)->toBeFalse()
        ->and((int) $row->deactivated_by)->toBe($this->admin->id)
        ->and($row->deactivated_at)->not->toBeNull()
        ->and(inSchool($this->alpha, fn () => Activity::latest('id')->value('body')))->toContain('Left the school')
        ->and(Assignment::availableOfficerIds($this->alpha->id)->all())->not->toContain($this->officer->id);

    ($this->post_)('reactivate')->assertSessionHasNoErrors();
    expect((bool) ($this->row)()->active)->toBeTrue()
        ->and(Assignment::availableOfficerIds($this->alpha->id)->all())->toContain($this->officer->id);
});

it('signs a deactivated person out on their next request', function () {
    ($this->post_)('deactivate');

    $this->actingAs($this->officer->fresh())->get('/s/alpha/inquiries')->assertNotFound();
    $this->actingAs($this->officer->fresh())->get('/')->assertRedirect('/login')->assertSessionHas('status', __('staff.accessEnded'));
    $this->assertGuest('web');
});

it('leaves a person who belongs to another school signed in there', function () {
    $this->officer->allSchools()->attach($this->bravo->id);
    ($this->post_)('deactivate');

    $this->actingAs($this->officer->fresh())->withSession(['school_id' => $this->alpha->id])->get('/s/bravo/inquiries')->assertStatus(403);
    $this->assertAuthenticated('web');
});

it('refuses deactivating yourself or an administrator you cannot match', function () {
    $this->actingAs($this->admin)->post("/settings/staff/{$this->admin->id}/deactivate")->assertSessionHasErrors('user');

    inSchool($this->alpha, fn () => Role::create(['name' => 'HR', 'guard_name' => 'web', 'school_id' => $this->alpha->id])
        ->givePermissionTo('users.view', 'users.edit'));
    $hr = staffIn($this->alpha, 'HR', 'hr@alpha.test');
    $this->actingAs($hr)->post("/settings/staff/{$this->admin->id}/deactivate")->assertSessionHasErrors('user');
});

it('sends a password reset only to active staff', function () {
    Notification::fake();
    config(['mail.default' => 'smtp']);
    Password::shouldReceive('sendResetLink')->once()->with(['email' => $this->officer->email]);

    ($this->post_)('password-reset')->assertSessionHasNoErrors();
    ($this->post_)('deactivate');
    ($this->post_)('password-reset')->assertNotFound();
});
