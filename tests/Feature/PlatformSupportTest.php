<?php

use App\Models\EducationGroup;
use App\Models\PlatformAuditLog;
use App\Models\School;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Notifications\StaffInviteNotification;
use App\Services\SupportMode;
use App\Support\Tenant;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

function superAdmin(): User
{
    return User::create([
        'name' => 'Operator', 'email' => 'operator@standardtouch.test', 'password' => bcrypt('secret'),
        'is_super_admin' => true,
    ]);
}

it('lets the super admin enter a school, logs it, and gives school permissions only while inside', function () {
    $school = makeSchool('support-a');
    $admin = superAdmin();

    $this->actingAs($admin)->post("/platform/schools/{$school->id}/enter", ["reason" => "Ticket 123 check"])->assertRedirect('/');

    expect(PlatformAuditLog::where('action', 'support.enter')->where('school_id', $school->id)->where('actor_id', $admin->id)->exists())->toBeTrue();

    // Inside support mode the school permission gate passes, so the settings screen is not refused (403).
    $status = $this->actingAs($admin)->withHeaders(['X-Inertia' => 'true'])->getJson('/settings')->status();
    expect($status)->not->toBe(403);
});

it('keeps the super admin out of school screens outside support mode', function () {
    makeSchool('support-b');
    $admin = superAdmin();

    $this->actingAs($admin)->getJson('/settings')->assertStatus(403);
});

it('ends support mode and logs the exit', function () {
    $school = makeSchool('support-c');
    $admin = superAdmin();

    $this->actingAs($admin)->post("/platform/schools/{$school->id}/enter", ["reason" => "Ticket 123 check"]);
    $this->actingAs($admin)->post('/platform/exit')->assertRedirect('/platform/schools');

    expect(PlatformAuditLog::where('action', 'support.exit')->where('school_id', $school->id)->exists())->toBeTrue();
    $this->actingAs($admin)->getJson('/settings')->assertStatus(403);
});

it('does not let a school staff member enter another school', function () {
    $school = makeSchool('support-d');
    $staff = staffIn($school, 'Finance officer');

    $this->actingAs($staff)->post("/platform/schools/{$school->id}/enter")->assertStatus(403);
});

it('creates a school in the chosen education group and logs it', function () {
    Queue::fake();
    Notification::fake();
    $group = EducationGroup::create(['name' => 'Chosen group', 'is_demo' => false]);
    $admin = superAdmin();

    $this->actingAs($admin)->post('/platform/schools', [
        'name' => 'New Test School',
        'education_group_id' => $group->id,
        'country_choice' => 'SA',
        'city' => 'Riyadh',
        'vat_percent' => 15,
        'admin_name' => 'First Admin',
        'admin_email' => 'first.admin@new-school.test',
        'demo_sections' => [],
    ])->assertRedirect('/platform/schools');

    $school = School::where('name', 'New Test School')->firstOrFail();
    expect($school->education_group_id)->toBe($group->id)
        ->and($school->country)->toBe('SA')
        ->and(PlatformAuditLog::where('action', 'school.create')->where('school_id', $school->id)->exists())->toBeTrue();

    expect(StaffInvitation::withoutGlobalScope('school')->where('school_id', $school->id)->where('email', 'first.admin@new-school.test')->pending()->exists())->toBeTrue()
        ->and(User::where('email', 'first.admin@new-school.test')->exists())->toBeFalse();
    Notification::assertSentOnDemand(StaffInviteNotification::class);
});

it('refuses school creation to anyone who is not the super admin', function () {
    $school = makeSchool('support-e');
    $staff = staffIn($school, 'School administrator');
    $group = EducationGroup::firstOrFail();

    $this->actingAs($staff)->post('/platform/schools', [
        'name' => 'Blocked', 'education_group_id' => $group->id, 'country_choice' => 'AE', 'city' => 'Dubai',
    ])->assertStatus(403);
});

it('refuses to switch the CRM off for a school that has no SIS', function () {
    $school = makeSchool('crm-keep-one');
    $admin = superAdmin();

    $this->actingAs($admin)->post("/platform/schools/{$school->id}/crm", ['enabled' => false])
        ->assertSessionHas('error');

    expect($school->fresh()->crm_enabled)->toBeTrue();
});

it('answers 404 on CRM pages when the CRM is off, and keeps settings open', function () {
    $school = makeSchool('crm-off');
    $school->update(['crm_enabled' => false]);
    $admin = staffIn($school, 'School administrator');

    $this->actingAs($admin)->withSession(['school_id' => $school->id])->getJson('/inquiries')->assertStatus(404);

    $status = $this->actingAs($admin)->withSession(['school_id' => $school->id])
        ->withHeaders(['X-Inertia' => 'true'])->getJson('/settings')->status();
    expect($status)->not->toBe(404);
});
