<?php

use App\Models\Family;
use App\Models\Guardian;
use Illuminate\Support\Facades\Hash;

/** A parent login in one school, with the given email and password. */
function parentLoginIn($school, string $email, string $password): Guardian
{
    return inSchool($school, function () use ($email, $password) {
        $family = Family::create(['name' => 'Shared', 'primary_phone' => '0501'.random_int(100000, 999999), 'primary_email' => $email]);

        return Guardian::create(['family_id' => $family->id, 'name' => 'Shared parent', 'email' => $email, 'password' => Hash::make($password), 'is_primary' => true]);
    });
}

it('signs a parent in when the email exists in one school only', function () {
    $alpha = makeSchool('alpha');
    $guardian = parentLoginIn($alpha, 'mo@example.test', 'pass-one');

    $this->post('/parent/login', ['email' => 'mo@example.test', 'password' => 'pass-one'])->assertRedirect('/parent');

    $this->assertAuthenticatedAs($guardian, 'parent');
    expect(session('school_id'))->toBe($alpha->id);
});

it('asks which school to open when the same email and password match two schools, and signs in nobody', function () {
    $alpha = makeSchool('alpha');
    $beta = makeSchool('beta');
    parentLoginIn($alpha, 'mo@example.test', 'same-pass');
    parentLoginIn($beta, 'mo@example.test', 'same-pass');

    $this->post('/parent/login', ['email' => 'mo@example.test', 'password' => 'same-pass'])
        ->assertRedirect()
        ->assertSessionHas('schoolChoices');
    $this->assertGuest('parent');
});

it('opens only the chosen school when the same password is used in two schools', function () {
    $alpha = makeSchool('alpha');
    $beta = makeSchool('beta');
    parentLoginIn($alpha, 'mo@example.test', 'same-pass');
    $betaGuardian = parentLoginIn($beta, 'mo@example.test', 'same-pass');

    $this->post('/parent/login', ['email' => 'mo@example.test', 'password' => 'same-pass', 'school' => 'beta'])
        ->assertRedirect('/parent');

    $this->assertAuthenticatedAs($betaGuardian, 'parent');
    expect(session('school_id'))->toBe($beta->id);
});

it('does not let a password from one school open another school with a different password', function () {
    $alpha = makeSchool('alpha');
    $beta = makeSchool('beta');
    parentLoginIn($alpha, 'mo@example.test', 'alpha-pass');
    parentLoginIn($beta, 'mo@example.test', 'beta-pass');

    $this->post('/parent/login', ['email' => 'mo@example.test', 'password' => 'alpha-pass'])->assertRedirect('/parent');

    expect(session('school_id'))->toBe($alpha->id);
    $this->post('/parent/logout');
    $this->post('/parent/login', ['email' => 'mo@example.test', 'password' => 'beta-pass', 'school' => 'alpha'])
        ->assertSessionHasErrors('email');
    $this->assertGuest('parent');
});
