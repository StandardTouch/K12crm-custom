<?php

use App\Support\Countries;
use App\Support\Money;
use Illuminate\Support\Carbon;

it('gives every country the same set of rules', function () {
    foreach (config('countries') as $pack) {
        foreach (['currency', 'decimals', 'vat_basis_points', 'weekend', 'phone', 'id_types', 'id_rules', 'authorities', 'documents', 'regulator', 'term_preset'] as $key) {
            expect($pack)->toHaveKey($key);
        }
        expect($pack['phone'])->toHaveKey('dial_code')
            ->and($pack['decimals'])->toBe(Money::decimals($pack['currency']));
    }
});

it('keeps the preset shape and order', function () {
    expect(Countries::codes())->toBe(['SA', 'AE', 'OM', 'BH', 'KW', 'QA']);
    expect(Countries::preset('OM'))->toMatchArray(['currency' => 'OMR', 'decimals' => 3, 'vat' => 500, 'timezone' => 'Asia/Muscat']);
    expect(Countries::pack(null))->toBeNull()->and(Countries::pack(''))->toBeNull();
});

it('presets the next academic year that has not started', function () {
    $om = Countries::termPreset('OM', Carbon::parse('2026-12-22'));
    expect($om)->toMatchArray(['name' => '2027-2028', 'starts_on' => '2027-08-30', 'ends_on' => '2028-06-10'])
        ->and($om['terms'])->toHaveCount(2);
    $ae = Countries::termPreset('AE', Carbon::parse('2026-06-01'));
    expect($ae['starts_on'])->toBe('2026-08-24')->and($ae['terms'])->toHaveCount(3);
    expect(Countries::termPreset('ZZ'))->toBeNull();
});

it('sends the preset to the new academic year screen', function () {
    $school = makeSchool('preset');
    $school->forceFill(['sis_enabled' => true])->save();
    $admin = staffIn($school->fresh(), 'School administrator');

    $this->actingAs($admin)->withSession(['school_id' => $school->id])->get('/sis/setup/years/create')
        ->assertOk()->assertInertia(fn ($page) => $page->where('country', 'AE')->has('preset.terms', 3));
});
