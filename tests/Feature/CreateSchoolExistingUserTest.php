<?php

use App\Models\EducationGroup;
use App\Models\School;
use App\Models\User;
use App\Notifications\AddedToSchoolNotification;
use App\Notifications\StaffResetPasswordNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    Notification::fake();
    Queue::fake();
    $this->super = User::create(['name' => 'Operator', 'email' => 'ex@standardtouch.test', 'password' => 'x', 'is_super_admin' => true]);
    $x = makeSchool('ex-x');
    $this->staff = staffIn($x, 'Teacher', 'staff@ex.test');
    $this->body = [
        'name' => 'Second School', 'new_group_name' => 'Second group', 'country_choice' => 'AE', 'city' => 'Dubai',
        'admin_name' => 'Staff', 'admin_email' => 'staff@ex.test',
    ];
});

it('asks to confirm and creates nothing', function () {
    $schools = School::count();

    $this->actingAs($this->super)->post('/platform/schools', $this->body)->assertSessionHasErrors('admin_email');

    expect(session('existingAdmin.schools'))->toContain('Ex-x School')
        ->and(School::count())->toBe($schools)
        ->and(EducationGroup::where('name', 'Second group')->exists())->toBeFalse();
});

it('adds and notifies the existing user once confirmed', function () {
    $this->actingAs($this->super)->post('/platform/schools', $this->body + ['confirm_existing_admin' => 1])->assertRedirect('/platform/schools');

    $school = School::where('name', 'Second School')->sole();
    expect($this->staff->schools()->where('schools.id', $school->id)->exists())->toBeTrue();
    app(PermissionRegistrar::class)->setPermissionsTeamId($school->id);
    expect($this->staff->fresh()->hasRole('School administrator'))->toBeTrue();
    Notification::assertSentTo($this->staff, AddedToSchoolNotification::class);
    Notification::assertNotSentTo($this->staff, StaffResetPasswordNotification::class);
});
