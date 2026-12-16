<?php

use App\Models\Campus;
use App\Models\EducationGroup;
use App\Models\Inquiry;
use App\Models\School;
use App\Models\User;
use Database\Seeders\DemoSeeder;

it('creates a Saudi school with SAR, 15% VAT and Riyadh time, and makes the creator its administrator', function () {
    $home = makeSchool('home');
    $admin = staffIn($home, 'School administrator');

    $this->actingAs($admin)->withSession(['school_id' => $home->id])
        ->post('/schools', ['name' => 'Nour Academy', 'country_choice' => 'SA', 'city' => 'Riyadh'])
        ->assertRedirect('/s/nour-academy/settings');

    $school = School::where('slug', 'nour-academy')->firstOrFail();
    expect($school->currency)->toBe('SAR')->and($school->vat_basis_points)->toBe(1500)->and($school->timezone)->toBe('Asia/Riyadh');
    expect($school->educationGroup->is($home->educationGroup))->toBeTrue();
    expect($admin->fresh()->schools->pluck('id')->all())->toContain($school->id);
    expect(Campus::withoutGlobalScopes()->where('school_id', $school->id)->count())->toBe(1);
});

it('asks for the Gulf country when it is not Saudi, UAE or Oman, and then uses that country', function () {
    $home = makeSchool('home');
    $admin = staffIn($home, 'School administrator');

    $this->actingAs($admin)->withSession(['school_id' => $home->id])
        ->post('/schools', ['name' => 'Bahrain Campus', 'country_choice' => 'other', 'city' => 'Manama'])
        ->assertSessionHasErrors('gulf_country');

    $this->actingAs($admin)->withSession(['school_id' => $home->id])
        ->post('/schools', ['name' => 'Bahrain Campus', 'country_choice' => 'other', 'gulf_country' => 'BH', 'city' => 'Manama'])
        ->assertRedirect();

    expect(School::where('slug', 'bahrain-campus')->value('currency'))->toBe('BHD');
});

it('does not let a user without settings rights create a school', function () {
    $home = makeSchool('home');
    $officer = staffIn($home, 'Admissions officer');

    $this->actingAs($officer)->withSession(['school_id' => $home->id])
        ->post('/schools', ['name' => 'Nope', 'country_choice' => 'AE'])->assertForbidden();
    $this->actingAs($officer)->withSession(['school_id' => $home->id])->get('/schools/new')->assertForbidden();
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
