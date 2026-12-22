<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Services\Sis\SisPolicy;
use Inertia\Testing\AssertableInertia;

it('keeps safeguarding, clinic and support plans from the principal and the group administrator, but not whole-school student access', function () {
    $school = s1School('sgv', true);
    foreach (['Principal', 'Group administrator'] as $role) {
        $user = staffIn($school, $role, strtolower(str_replace(' ', '', $role)).'@sgv.test');
        expect(inSchool($school, fn () => $user->can('sis_safeguarding.view') || $user->can('sis_clinic.view') || $user->can('sis_support.view')))->toBeFalse();
        expect(inSchool($school, fn () => SisPolicy::seesWholeSchool($user)))->toBeTrue();
    }
});

it('lands each care role on its own wellbeing tab', function () {
    $school = s1School('sgv-tabs', true);
    $cases = ['Nurse' => 'clinic', 'Counsellor' => 'support', 'Safeguarding lead' => 'safeguarding'];
    foreach ($cases as $role => $tab) {
        $user = staffIn($school, $role, strtolower(str_replace(' ', '', $role)).'@sgvt.test');
        $this->actingAs($user)->withSession(['school_id' => $school->id])->get('/sis/wellbeing')
            ->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('tab', $tab));
    }
});

it('shows the wellbeing nav entry to a nurse', function () {
    $school = s1School('sgv-nav', true);
    $nurse = staffIn($school, 'Nurse');
    $this->actingAs($nurse)->withSession(['school_id' => $school->id])->get('/sis')
        ->assertInertia(fn (AssertableInertia $p) => $p->where('sis.nav', fn ($nav) => collect($nav)->pluck('label')->contains('sis_nav.wellbeing')));
});
