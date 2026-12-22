<?php

use App\Models\EducationGroup;
use App\Models\School;
use App\Models\Sis\AcademicYear;
use App\Models\User;
use App\Providers\FortifyServiceProvider;
use App\Support\Tenant;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Queue;

// Demo loaders, the platform demo tick and the demo sign-in lists only work in demo schools.

it('refuses Load demo data on a live school and creates no demo staff', function () {
    $live = makeLiveSchool('live-a');
    $admin = staffIn($live, 'School administrator', 'admin@live-a.test');

    $this->actingAs($admin)->withSession(['school_id' => $live->id])
        ->post('/settings/demo/load', ['sections' => ['admissions']])
        ->assertForbidden();

    expect(User::where('email', 'like', '%@live-a.demo')->exists())->toBeFalse();
});

it('still loads demo data in a demo school', function () {
    $demo = makeSchool('demo-a');
    $admin = staffIn($demo, 'School administrator', 'admin@demo-a.test');

    $this->actingAs($admin)->withSession(['school_id' => $demo->id])
        ->post('/settings/demo/load', ['sections' => ['admissions']])
        ->assertRedirect();
});

it('DemoSeeder::loadSections throws on a live school', function () {
    $live = makeLiveSchool('live-b');

    expect(fn () => (new DemoSeeder)->loadSections($live, ['admissions']))
        ->toThrow(DomainException::class);
});

it('refuses demo sections on a school that is not a demo school, and creates the school in the demo case', function () {
    Queue::fake();
    $group = EducationGroup::create(['name' => 'Live group', 'is_demo' => false]);
    $super = User::create(['name' => 'Op', 'email' => 'op-demo@platform.test', 'password' => bcrypt('x'), 'is_super_admin' => true]);
    $payload = [
        'name' => 'Live New', 'education_group_id' => $group->id, 'country_choice' => 'AE', 'city' => 'Dubai',
        'vat_percent' => 5, 'admin_name' => 'A', 'admin_email' => 'a@live-new.test', 'demo_sections' => ['setup'],
    ];

    $this->actingAs($super)->withSession([])->post('/platform/schools', $payload)
        ->assertSessionHasErrors('demo_sections');
    expect(School::where('name', 'Live New')->exists())->toBeFalse();

    $this->actingAs($super)->withSession([])->post('/platform/schools', ['is_demo' => true, 'name' => 'Demo New'] + array_diff_key($payload, ['name' => true]))
        ->assertRedirect();
    expect(School::where('name', 'Demo New')->value('is_demo'))->toBeTrue();
});

it('refuses the platform SIS demo load for a live school', function () {
    $live = makeLiveSchool('live-sis');
    $live->forceFill(['sis_enabled' => true, 'sis_enabled_at' => now()])->save();
    $super = User::create(['name' => 'Op', 'email' => 'op-sis@platform.test', 'password' => bcrypt('x'), 'is_super_admin' => true]);

    $this->actingAs($super)->withSession([])->post("/platform/schools/{$live->id}/sis-demo")
        ->assertSessionHas('error');

    Tenant::set($live);
    expect(AcademicYear::count())->toBe(0);
    Tenant::clear();
});

it('lists no demo parents and no demo password when only live schools have demo guardians', function () {
    config(['demo.enabled' => true]);
    $live = makeLiveSchool('live-parent');
    [$family, $guardian] = familyIn($live, 'Live Family');
    $guardian->forceFill(['is_demo' => true, 'is_primary' => true])->save();

    $this->get('/parent/login')->assertInertia(fn ($page) => $page
        ->where('demoParents', [])
        ->where('demoPassword', null));
});

it('refuses the Fake driver on a live school and saves it on a demo school', function () {
    $live = makeLiveSchool('live-fake');
    $admin = staffIn($live, 'School administrator', 'admin@live-fake.test');
    $this->actingAs($admin)->withSession(['school_id' => $live->id])
        ->post('/settings/integration', ['service' => 'sms', 'driver' => 'fake'])
        ->assertSessionHas('error');

    $demo = makeSchool('demo-fake');
    $demoAdmin = staffIn($demo, 'School administrator', 'admin@demo-fake.test');
    $this->actingAs($demoAdmin)->withSession(['school_id' => $demo->id])
        ->post('/settings/integration', ['service' => 'sms', 'driver' => 'fake'])
        ->assertSessionHas('success');
});

it('shares the school demo flag and no global demo prop', function () {
    $live = makeLiveSchool('live-prop');
    $admin = staffIn($live, 'School administrator', 'admin@live-prop.test');

    $this->actingAs($admin)->withSession(['school_id' => $live->id])->get('/settings')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('school.isDemo', false));
});

it('excludes demo users linked to a live school from the staff sign-in list', function () {
    config(['demo.enabled' => true]);
    $live = makeLiveSchool('live-staff');
    $user = staffIn($live, 'Admissions officer', 'x@live-staff.test');
    $user->forceFill(['is_demo' => true])->save();

    expect(collect(FortifyServiceProvider::demoAccounts())->pluck('email'))->not->toContain('x@live-staff.test');
});
