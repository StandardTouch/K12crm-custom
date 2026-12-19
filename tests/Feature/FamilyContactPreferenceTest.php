<?php

use App\Models\Family;
use App\Models\Guardian;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('prefs');
    [, $this->guardian] = familyIn($this->school, 'Pref');
    $this->session = ['school_id' => $this->school->id];
});

it('lets a parent choose a channel the family has a contact detail for', function () {
    $this->actingAs($this->guardian, 'parent')->withSession($this->session)
        ->post('/parent/preferences', ['preferred_channel' => 'sms'])
        ->assertSessionHasNoErrors();

    $family = inSchool($this->school, fn () => Family::find($this->guardian->family_id));
    expect($family->preferred_channel)->toBe('sms');
});

it('refuses a channel the family has no contact for', function () {
    inSchool($this->school, fn () => Family::find($this->guardian->family_id)->update(['primary_phone' => null]));

    $this->actingAs($this->guardian, 'parent')->withSession($this->session)
        ->post('/parent/preferences', ['preferred_channel' => 'whatsapp'])
        ->assertSessionHasErrors('preferred_channel');

    expect(inSchool($this->school, fn () => Family::find($this->guardian->family_id)->preferred_channel))->toBeNull();
});

it('shows the screen to a signed-in parent', function () {
    $this->actingAs($this->guardian, 'parent')->withSession($this->session)
        ->get('/parent/preferences')->assertOk();
});
