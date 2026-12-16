<?php

use App\Support\Money;

it('uses the decimal places each currency has', function () {
    expect(Money::decimals('AED'))->toBe(2)->and(Money::decimals('SAR'))->toBe(2)->and(Money::decimals('QAR'))->toBe(2);
    expect(Money::decimals('OMR'))->toBe(3)->and(Money::decimals('BHD'))->toBe(3)->and(Money::decimals('KWD'))->toBe(3);

    expect(Money::toMinor('12.5', 'SAR'))->toBe(1250);
    expect(Money::toMinor('12.500', 'OMR'))->toBe(12500);
    expect(Money::format(12500, 'OMR'))->toBe('OMR 12.500');
    expect(Money::format(1250, 'AED'))->toBe('AED 12.50');
});

it('creates a school with the country VAT default, or the rate the admin typed', function () {
    $home = makeSchool('home');
    $admin = staffIn($home, 'School administrator');

    $this->actingAs($admin)->withSession(['school_id' => $home->id])
        ->post('/schools', ['name' => 'Muscat Academy', 'country_choice' => 'OM', 'city' => 'Muscat'])->assertRedirect();
    expect(App\Models\School::where('slug', 'muscat-academy')->first()->vat_basis_points)->toBe(500);

    $this->actingAs($admin)->withSession(['school_id' => $home->id])
        ->post('/schools', ['name' => 'Manama Academy', 'country_choice' => 'other', 'gulf_country' => 'BH', 'city' => 'Manama', 'vat_percent' => 7.5, 'currency' => 'bhd'])->assertRedirect();
    $school = App\Models\School::where('slug', 'manama-academy')->first();
    expect($school->vat_basis_points)->toBe(750)->and($school->currency)->toBe('BHD');
});
