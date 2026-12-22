<?php

use App\Models\Sis\AuthorityProfile;
use App\Models\Sis\AuthoritySubmission;

require_once __DIR__.'/../../Support/SisS1Helpers.php';

function authoritySchool(string $slug, string $country)
{
    $school = s1School($slug, true);
    $school->update(['country' => $country]);

    return $school->fresh();
}

function authorityKeys($test, $school, string $role = 'Registrar'): array
{
    $keys = [];
    $test->actingAs(staffIn($school, $role))->withSession(['school_id' => $school->id])
        ->get('/sis/registrar?tab=authority')->assertOk()
        ->assertInertia(function ($page) use (&$keys) {
            $keys = collect($page->toArray()['props']['authorities'])->pluck('key')->all();
        });

    return $keys;
}

function khdaProfile($school): void
{
    inSchool($school, fn () => AuthorityProfile::create(['country' => 'AE', 'authority' => 'khda', 'effective_from' => '2026-01-01', 'is_active' => true]));
}

it('lists the Saudi authorities and refuses KHDA', function () {
    khdaProfile(authoritySchool('ae-one', 'AE'));
    $school = authoritySchool('riyadh', 'SA');

    expect(authorityKeys($this, $school))->toBe(['noor', 'madares', 'other']);
    $this->post('/sis/registrar/authority', ['authority' => 'khda'])->assertSessionHasErrors('authority');
    expect(AuthoritySubmission::withoutGlobalScopes()->count())->toBe(0);
});

it('lists every UAE authority without profiles', function () {
    expect(authorityKeys($this, authoritySchool('ae-two', 'AE')))->toBe(['khda', 'adek_esis', 'other']);
});

it('narrows to the active profiles', function () {
    $school = authoritySchool('ae-three', 'AE');
    khdaProfile($school);

    expect(authorityKeys($this, $school))->toBe(['khda']);
});

it('needs the edit permission to generate', function () {
    $school = authoritySchool('ae-four', 'AE');

    $this->actingAs(staffIn($school, 'Admissions officer'))->withSession(['school_id' => $school->id])
        ->post('/sis/registrar/authority', ['authority' => 'khda'])->assertForbidden();
});
