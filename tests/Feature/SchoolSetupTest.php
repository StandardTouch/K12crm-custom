<?php

use App\Models\Campus;
use App\Models\EducationGroup;
use App\Models\Inquiry;
use App\Models\School;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Hash;
use App\Models\PlatformAuditLog;

function platformAdmin(): User
{
    $u = new User;
    $u->forceFill(['name' => 'Platform', 'email' => 'platform-'.uniqid().'@standardtouch.test', 'password' => Hash::make('secret-pass-123'), 'is_super_admin' => true])->save();

    return $u;
}

it('creates a Saudi school from the platform with SAR, 15% VAT and Riyadh time', function () {
    $home = makeSchool('home');

    $this->actingAs(platformAdmin())->post('/platform/schools', [
        'name' => 'Nour Academy', 'country_choice' => 'SA', 'city' => 'Riyadh', 'education_group_id' => $home->education_group_id,
        'admin_name' => 'Nour Admin', 'admin_email' => 'admin@nour.test',
    ])->assertRedirect('/platform/schools');

    $school = School::where('slug', 'nour-academy')->firstOrFail();
    expect($school->currency)->toBe('SAR')->and($school->vat_basis_points)->toBe(1500)->and($school->timezone)->toBe('Asia/Riyadh');
    expect($school->educationGroup->is($home->educationGroup))->toBeTrue();
    expect(Campus::withoutGlobalScopes()->where('school_id', $school->id)->count())->toBe(1);
    expect(PlatformAuditLog::where('action', 'school.create')->exists())->toBeTrue();
});

it('asks for the Gulf country when it is not Saudi, UAE or Oman, and then uses that country', function () {
    $home = makeSchool('home');
    $super = platformAdmin();
    $base = ['name' => 'Bahrain Campus', 'country_choice' => 'other', 'city' => 'Manama', 'education_group_id' => $home->education_group_id, 'admin_name' => 'Bah Admin', 'admin_email' => 'admin@bah.test'];

    $this->actingAs($super)->post('/platform/schools', $base)->assertSessionHasErrors('gulf_country');
    $this->actingAs($super)->post('/platform/schools', $base + ['gulf_country' => 'BH'])->assertRedirect();

    expect(School::where('slug', 'bahrain-campus')->value('currency'))->toBe('BHD');
});

it('does not let a school administrator create a school from the school app', function () {
    $home = makeSchool('home');
    $admin = staffIn($home, 'School administrator');

    $this->actingAs($admin)->withSession(['school_id' => $home->id])->get('/schools/new')->assertNotFound();
    expect($this->actingAs($admin)->withSession(['school_id' => $home->id])->post('/schools', ['name' => 'Nope', 'country_choice' => 'AE', 'city' => 'Dubai'])->status())->toBeIn([404, 405]);
    expect(School::where('slug', 'nope')->exists())->toBeFalse();
    $this->actingAs($admin)->withSession(['school_id' => $home->id])->post('/platform/schools', ['name' => 'Nope'])->assertForbidden();
});

it('loads chosen demo sections into one school, pulls in what they need, and skips them when repeated', function () {
    $home = makeSchool('home');
    $group = EducationGroup::first();
    $school = School::create([
        'education_group_id' => $group->id, 'name' => 'Empty School', 'slug' => 'empty-school', 'city' => 'Muscat', 'country' => 'OM',
        'currency' => 'OMR', 'vat_basis_points' => 500, 'timezone' => 'Asia/Muscat', 'default_locale' => 'en', 'theme' => 'standard',
        'is_demo' => false, 'settings' => ['setup' => []],
    ]);

    $first = (new DemoSeeder)->loadSections($school, ['admissions']);
    expect($first['loaded'])->toContain('structure', 'staff', 'admissions');

    $again = (new DemoSeeder)->loadSections($school, ['admissions']);
    expect($again['loaded'])->toBe([])->and($again['skipped'])->toContain('admissions');

    expect(Inquiry::withoutGlobalScopes()->where('school_id', $school->id)->where('is_demo', true)->exists())->toBeTrue();
    expect(User::where('email', 'like', '%@empty-school.demo')->exists())->toBeTrue();
});
