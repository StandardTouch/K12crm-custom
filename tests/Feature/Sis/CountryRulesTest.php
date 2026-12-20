<?php

use App\Models\School;
use App\Models\Sis\AuthorityProfile;
use App\Services\Sis\CountryRules;

/** A school in a country with SIS on or off. */
function ctrSchool(string $slug, string $country, bool $on = true): School
{
    $school = makeSchool($slug);
    $school->forceFill(['country' => $country, 'sis_enabled' => $on, 'sis_enabled_at' => $on ? now() : null])->save();

    return $school->fresh();
}

it('checks ID numbers against the country and ID type', function () {
    expect(CountryRules::validateId('SA', 'national', '1234567890'))->toBeTrue()
        ->and(CountryRules::validateId('SA', 'national', '2234567890'))->toBeFalse()
        ->and(CountryRules::validateId('SA', 'national', '123456789'))->toBeFalse()
        ->and(CountryRules::validateId('SA', 'iqama', '2123456789'))->toBeTrue()
        ->and(CountryRules::validateId('SA', 'iqama', '1123456789'))->toBeFalse()
        ->and(CountryRules::validateId('AE', 'emirates_id', '784-1990-1234567-1'))->toBeTrue()
        ->and(CountryRules::validateId('AE', 'emirates_id', '784199012345671'))->toBeTrue()
        ->and(CountryRules::validateId('AE', 'emirates_id', '785-1990-1234567-1'))->toBeFalse()
        ->and(CountryRules::validateId('AE', 'emirates_id', '784-1990-123456-1'))->toBeFalse()
        ->and(CountryRules::validateId('OM', 'civil', '12345678'))->toBeTrue()
        ->and(CountryRules::validateId('OM', 'civil', '123456789'))->toBeTrue()
        ->and(CountryRules::validateId('OM', 'civil', '1234567890'))->toBeFalse()
        ->and(CountryRules::validateId('QA', 'qid', '12345678901'))->toBeTrue()
        ->and(CountryRules::validateId('QA', 'qid', '1234567890'))->toBeFalse()
        ->and(CountryRules::validateId('BH', 'cpr', '123456789'))->toBeTrue()
        ->and(CountryRules::validateId('KW', 'civil', '123456789012'))->toBeTrue()
        ->and(CountryRules::validateId('KW', 'civil', '12345678901'))->toBeFalse()
        ->and(CountryRules::validateId('SA', 'emirates_id', '784199012345671'))->toBeFalse()
        ->and(CountryRules::validateId('XX', 'passport', 'AB123456'))->toBeFalse();
});

it('lists the authorities and ID types for each country', function () {
    expect(CountryRules::authorities('AE'))->toContain('khda')->toContain('adek_esis')
        ->and(CountryRules::authorities('SA'))->toContain('noor')->toContain('madares')
        ->and(CountryRules::authorities('SA'))->not->toContain('khda')
        ->and(CountryRules::idTypes('AE'))->toContain('emirates_id')
        ->and(CountryRules::idTypes('SA'))->toContain('national')->toContain('iqama')
        ->and(CountryRules::currency('OM'))->toBe('OMR')
        ->and(CountryRules::known('ZZ'))->toBeFalse();
});

it('saves an authority profile for the school country and refuses one from another country', function () {
    $ae = ctrSchool('ctr-ae', 'AE');
    $registrar = staffIn($ae, 'Registrar');

    $this->actingAs($registrar)->withSession(['school_id' => $ae->id])
        ->post('/sis/setup/country', ['authority' => 'khda', 'format_version' => 'unverified', 'effective_from' => '2026-09-01'])
        ->assertRedirect();

    $profile = AuthorityProfile::withoutGlobalScopes()->where('school_id', $ae->id)->first();
    expect($profile)->not->toBeNull()
        ->and($profile->country)->toBe('AE')
        ->and($profile->authority)->toBe('khda')
        ->and($profile->campus_id)->toBeNull();

    $this->actingAs($registrar)->withSession(['school_id' => $ae->id])
        ->post('/sis/setup/country', ['authority' => 'noor', 'effective_from' => '2026-09-01'])
        ->assertSessionHasErrors('authority');
});

it('serves the country page to a registrar, refuses a teacher, and returns 404 with SIS off', function () {
    $on = ctrSchool('ctr-on', 'SA');
    $off = ctrSchool('ctr-off', 'SA', false);
    $registrar = staffIn($on, 'Registrar');
    $teacher = staffIn($on, 'Teacher');

    $this->actingAs($registrar)->withSession(['school_id' => $on->id])->get('/sis/setup/country')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Sis/Setup/Country', false)->where('country', 'SA')->has('idTypes', 3));
    $this->actingAs($teacher)->withSession(['school_id' => $on->id])->get('/sis/setup/country')->assertForbidden();
    $this->actingAs(staffIn($off, 'Registrar'))->withSession(['school_id' => $off->id])->get('/sis/setup/country')->assertNotFound();
});
