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
