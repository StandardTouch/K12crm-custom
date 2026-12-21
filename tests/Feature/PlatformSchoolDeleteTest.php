<?php

use App\Models\Campus;
use App\Models\School;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    Tenant::clear();
    $this->super = new User;
    $this->super->forceFill(['name' => 'Platform', 'email' => 'platform-delete@standardtouch.demo', 'password' => Hash::make('secret-pass-123'), 'is_super_admin' => true])->save();
});

it('removes a test school and its data when the name is typed exactly', function () {
    $school = makeSchool('delete-me');
    $school->update(['name' => 'Test delete me', 'is_demo' => false]);
    $campusId = Campus::withoutGlobalScopes()->where('school_id', $school->id)->value('id');
    expect($campusId)->not->toBeNull();

    $this->actingAs($this->super, 'web')->post("/platform/schools/{$school->id}/delete", ['confirm_name' => 'Test delete me'])->assertRedirect('/platform/schools');

    expect(School::withoutGlobalScopes()->whereKey($school->id)->exists())->toBeFalse();
    expect(Campus::withoutGlobalScopes()->where('school_id', $school->id)->exists())->toBeFalse();
});

it('refuses a school that is neither demo nor named Test', function () {
    $school = makeSchool('keep-me');
    $school->update(['name' => 'Al Noor School', 'is_demo' => false]);

    $this->actingAs($this->super, 'web')->post("/platform/schools/{$school->id}/delete", ['confirm_name' => 'Al Noor School'])->assertSessionHasErrors('confirm_name');

    expect(School::withoutGlobalScopes()->whereKey($school->id)->exists())->toBeTrue();
});

it('does nothing when the typed name does not match', function () {
    $school = makeSchool('typo');
    $school->update(['name' => 'Test typo', 'is_demo' => false]);

    $this->actingAs($this->super, 'web')->post("/platform/schools/{$school->id}/delete", ['confirm_name' => 'Test typo x'])->assertSessionHasErrors('confirm_name');

    expect(School::withoutGlobalScopes()->whereKey($school->id)->exists())->toBeTrue();
});

it('treats a school named just Test as a test school', function () {
    $school = makeSchool('just-test');
    $school->update(['name' => 'Test', 'is_demo' => false]);

    $this->actingAs($this->super, 'web')->post("/platform/schools/{$school->id}/delete", ['confirm_name' => 'Test'])->assertRedirect('/platform/schools');

    expect(School::withoutGlobalScopes()->whereKey($school->id)->exists())->toBeFalse();
});

it('removes users left with no school when their school is deleted, but keeps super admins and users with another school', function () {
    $school = makeSchool('leftover');
    $school->update(['name' => 'Test leftover', 'is_demo' => false]);
    $other = makeSchool('other-home');
    $other->update(['name' => 'Al Noor', 'is_demo' => false]);

    $alone = new User;
    $alone->forceFill(['name' => 'Alone', 'email' => 'alone@example.test', 'password' => Hash::make('x')])->save();
    $alone->schools()->attach($school->id);
    $moved = new User;
    $moved->forceFill(['name' => 'Moved', 'email' => 'moved@example.test', 'password' => Hash::make('x')])->save();
    $moved->schools()->attach([$school->id, $other->id]);

    $this->actingAs($this->super, 'web')->post("/platform/schools/{$school->id}/delete", ['confirm_name' => 'Test leftover'])->assertRedirect('/platform/schools');

    expect(User::withoutGlobalScopes()->whereKey($alone->id)->exists())->toBeFalse();
    expect(User::withoutGlobalScopes()->whereKey($moved->id)->exists())->toBeTrue();
    expect(User::withoutGlobalScopes()->whereKey($this->super->id)->exists())->toBeTrue();
});

it('deletes users with no school only when delete is typed', function () {
    $loner = new User;
    $loner->forceFill(['name' => 'Loner', 'email' => 'loner@example.test', 'password' => Hash::make('x')])->save();

    $this->actingAs($this->super, 'web')->post('/platform/users/orphans/delete', ['confirm_text' => 'yes'])->assertSessionHasErrors('confirm_text');
    expect(User::withoutGlobalScopes()->whereKey($loner->id)->exists())->toBeTrue();

    $this->actingAs($this->super, 'web')->post('/platform/users/orphans/delete', ['confirm_text' => 'delete'])->assertRedirect('/platform/schools');
    expect(User::withoutGlobalScopes()->whereKey($loner->id)->exists())->toBeFalse();
    expect(User::withoutGlobalScopes()->whereKey($this->super->id)->exists())->toBeTrue();
});
