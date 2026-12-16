<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;

it('signs a staff member in with Fortify and starts them in their first school', function () {
    $school = makeSchool('alpha');
    $user = staffIn($school, 'Admissions manager', 'ana@alpha.test');

    $this->post('/login', ['email' => 'ana@alpha.test', 'password' => 'secret'])->assertRedirect('/');

    $this->assertAuthenticatedAs($user, 'web');
    expect(session('school_id'))->toBe($school->id);
});

it('refuses a wrong password without signing in', function () {
    $school = makeSchool('alpha');
    staffIn($school, 'Admissions manager', 'ana@alpha.test');

    $this->post('/login', ['email' => 'ana@alpha.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
    $this->assertGuest('web');
});

it('sends a user with two-factor on to the challenge before they are signed in', function () {
    $school = makeSchool('alpha');
    $user = staffIn($school, 'Admissions manager', 'ana@alpha.test');
    $user->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_recovery_codes' => encrypt(['abc-123']), 'two_factor_confirmed_at' => now()])->save();

    $this->post('/login', ['email' => 'ana@alpha.test', 'password' => 'secret'])->assertRedirect('/two-factor-challenge');
    $this->assertGuest('web');
});

it('shows the two-factor challenge only after a password check, and the security page to signed-in staff', function () {
    $school = makeSchool('alpha');
    $user = staffIn($school, 'Admissions manager');

    $this->withSession(['login.id' => $user->id])->get('/two-factor-challenge')->assertOk();
    $this->actingAs($user)->withSession(['school_id' => $school->id])->get('/security')->assertOk();
});

it('signs a guest who is not signed in out of the staff app', function () {
    $this->get('/inquiries')->assertRedirect('/login');
});

it('signs a staff member out after the idle timeout', function () {
    $school = makeSchool('alpha');
    $user = staffIn($school, 'Admissions manager');

    $this->actingAs($user)->withSession(['school_id' => $school->id, 'last_active_at' => now()->subMinutes(31)->timestamp])
        ->get('/inquiries')
        ->assertRedirect('/login')
        ->assertSessionHas('status');

    $this->assertGuest('web');
});

it('keeps a staff member signed in while they are active', function () {
    $school = makeSchool('alpha');
    $user = staffIn($school, 'Admissions manager');

    $this->actingAs($user)->withSession(['school_id' => $school->id, 'last_active_at' => now()->subMinutes(5)->timestamp])
        ->get('/inquiries')
        ->assertOk();
});

it('serves staff pages under the school URL and refuses schools the user is not in', function () {
    $alpha = makeSchool('alpha');
    $bravo = makeSchool('bravo');
    $user = staffIn($alpha, 'Admissions manager');

    $this->actingAs($user)->get('/s/alpha/inquiries')->assertOk();
    $this->actingAs($user)->get('/s/bravo/inquiries')->assertNotFound();
    $this->actingAs($user)->get('/s/nowhere/inquiries')->assertNotFound();
});

it('starts a password reset from the sign-in pages', function () {
    $school = makeSchool('alpha');
    staffIn($school, 'Admissions manager', 'ana@alpha.test');

    $this->get('/forgot-password')->assertOk();
    $this->post('/forgot-password', ['email' => 'ana@alpha.test'])->assertSessionHas('status');
});

it('keeps parent sign-in separate from staff sign-in', function () {
    $school = makeSchool('alpha');
    [, $guardian] = familyIn($school, 'Parent');

    $this->post('/parent/login', ['email' => $guardian->email, 'password' => 'secret'])->assertRedirect('/parent');
    $this->assertAuthenticatedAs($guardian, 'parent');
    $this->assertGuest('web');
});
