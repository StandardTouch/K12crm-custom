<?php

use App\Models\Activity;
use App\Models\Campus;
use App\Models\User;
use App\Services\StaffInvites;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    Notification::fake();
    $this->alpha = makeSchool('alpha');
    $this->admin = staffIn($this->alpha, 'School administrator');
    $this->campusId = inSchool($this->alpha, fn () => Campus::first()->id);
    $this->invite = function (string $email = 'new@alpha.test') {
        $role = Role::where('school_id', $this->alpha->id)->where('name', 'Admissions officer')->value('id');
        $result = StaffInvites::invite($this->alpha, $email, 'New Person', [$role], [$this->campusId], $this->admin);

        return [$result['invitation'], Str::afterLast($result['link'], '/')];
    };
    $secret = Str::random(16);
    $this->form = ['name' => 'New Person', 'password' => $secret, 'password_confirmation' => $secret];
});

it('lets a new person set a password and join', function () {
    [$inv, $token] = ($this->invite)();

    $this->get('/invite/'.$token)->assertOk()->assertInertia(fn ($page) => $page->where('needsPassword', true));
    $this->post('/invite/'.$token, $this->form)->assertRedirect('/login')->assertSessionHas('status');

    $user = User::where('email', 'new@alpha.test')->sole();
    app(PermissionRegistrar::class)->setPermissionsTeamId($this->alpha->id);
    expect($user->schools()->pluck('schools.id')->all())->toBe([$this->alpha->id])
        ->and($user->hasRole('Admissions officer'))->toBeTrue()
        ->and(DB::table('campus_user')->where('user_id', $user->id)->value('campus_id'))->toBe($this->campusId)
        ->and($inv->fresh()->accepted_user_id)->toBe($user->id)
        ->and($inv->fresh()->accepted_at)->not->toBeNull()
        ->and(inSchool($this->alpha, fn () => Activity::where('user_id', $user->id)->exists()))->toBeTrue();

    $this->get('/login')->assertInertia(fn ($page) => $page->has('status')->where('status', __('staff.accepted', ['school' => $this->alpha->name])));
});

it('works only once', function () {
    [, $token] = ($this->invite)();

    $this->post('/invite/'.$token, $this->form)->assertRedirect('/login');
    $this->post('/invite/'.$token, $this->form)->assertNotFound();
});

it('refuses an expired link', function () {
    [, $token] = ($this->invite)();
    $this->travel(8)->days();

    $this->get('/invite/'.$token)->assertInertia(fn ($page) => $page->where('invalid', true));
    $this->post('/invite/'.$token, $this->form)->assertNotFound();
});

it('links an existing account without changing its password', function () {
    $old = Str::random(16);
    $user = User::create(['name' => 'Known', 'email' => 'known@alpha.test', 'password' => $old]);
    [, $token] = ($this->invite)('known@alpha.test');

    $this->get('/invite/'.$token)->assertInertia(fn ($page) => $page->where('needsPassword', false));
    $this->post('/invite/'.$token, $this->form)->assertRedirect('/login');

    expect(Hash::check($old, $user->fresh()->password))->toBeTrue()
        ->and($user->schools()->count())->toBe(1);
});

it('sends a signed-in staff user away and refuses a token of the wrong shape', function () {
    [, $token] = ($this->invite)();

    $this->get('/invite/short')->assertNotFound();
    $this->actingAs($this->admin)->get('/invite/'.$token)->assertRedirect();
});

it('lets a signed-in parent of another school open a valid link', function () {
    $bravo = makeSchool('bravo');
    [, $guardian] = familyIn($bravo);
    [, $token] = ($this->invite)();

    $this->actingAs($guardian, 'parent')->get('/invite/'.$token)->assertInertia(fn ($page) => $page->where('invalid', false));
});
