<?php

use App\Models\Guardian;
use App\Models\School;
use App\Models\User;
use App\Models\Sis\StudentGuardian;
use Illuminate\Support\Facades\Route;

/**
 * Phase 5 (SIS) smoke test: with the full demo loaded, every SIS page without a record id opens for each demo role
 * without a server error, and the parent child page and student tabs open too.
 */
it('opens every SIS page for each demo role without a server error', function () {
    $this->seed(\Database\Seeders\DemoSeeder::class);
    $school = School::where('slug', 'al-basma')->firstOrFail();

    $paths = collect(Route::getRoutes())
        ->filter(fn ($r) => in_array('GET', $r->methods()) && str_starts_with($r->uri(), 'sis') && ! str_contains($r->uri(), '{'))
        ->map(fn ($r) => '/'.$r->uri())->unique()->values();
    expect($paths->count())->toBeGreaterThan(15);

    $roles = ['admin', 'principal', 'registrar', 'teacher', 'homeroom-teacher', 'head-of-department', 'nurse', 'counsellor', 'safeguarding-lead'];
    $failures = [];
    foreach ($roles as $role) {
        $user = User::where('email', $role.'@'.$school->slug.'.demo')->first();
        if (! $user) {
            $failures[] = "missing demo user $role";
            continue;
        }
        foreach ($paths as $path) {
            $status = $this->actingAs($user)->withSession(['school_id' => $school->id])->get($path)->status();
            if ($status >= 500) {
                $failures[] = "$role $path $status";
            }
        }
    }

    // Student page with every tab, as the school administrator.
    $admin = User::where('email', 'admin@'.$school->slug.'.demo')->firstOrFail();
    \App\Support\Tenant::set($school);
    $student = \App\Models\Student::whereNotNull('student_no')->firstOrFail();
    $tabs = ['overview', 'history', 'family', 'attendance', 'grades', 'reports', 'progress', 'safety', 'wellbeing', 'documents', 'audit', 'fees', 'lifecycle', 'achievements'];
    \App\Support\Tenant::clear();
    foreach ($tabs as $tab) {
        $status = $this->actingAs($admin)->withSession(['school_id' => $school->id])->get("/sis/students/{$student->id}?tab={$tab}")->status();
        if ($status >= 400) {
            $failures[] = "student tab $tab $status";
        }
    }

    // Parent child page for a linked guardian.
    \App\Support\Tenant::set($school);
    $link = StudentGuardian::where('can_view', true)->where('restricted', false)->firstOrFail();
    $guardian = Guardian::findOrFail($link->guardian_id);
    \App\Support\Tenant::clear();
    $status = $this->actingAs($guardian, 'parent')->get("/parent/sis/children/{$link->student_id}")->status();
    if ($status >= 400) {
        $failures[] = "parent child page $status";
    }

    expect($failures)->toBe([]);
});

it('gives a school created before Phase 5 its SIS roles and permissions when SIS is switched on', function () {
    $group = \App\Models\EducationGroup::create(['name' => 'Old group']);
    $school = School::create(['education_group_id' => $group->id, 'city' => 'Dubai', 'name' => 'Old School', 'slug' => 'old-school', 'country' => 'AE', 'currency' => 'AED', 'timezone' => 'Asia/Dubai']);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($school->id);
    $admin = \Spatie\Permission\Models\Role::create(['name' => 'School administrator', 'guard_name' => 'web', 'school_id' => $school->id]);
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'inquiries.view', 'guard_name' => 'web']);
    $admin->givePermissionTo('inquiries.view');

    \App\Services\Sis\Sis::enable($school);

    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($school->id);
    $admin->refresh();
    expect($admin->hasPermissionTo('sis.access'))->toBeTrue()
        ->and($admin->hasPermissionTo('inquiries.view'))->toBeTrue()
        ->and(\Spatie\Permission\Models\Role::where('school_id', $school->id)->where('name', 'Teacher')->exists())->toBeTrue();
});
