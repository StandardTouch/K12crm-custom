<?php

use App\Models\LookupValue;
use App\Services\Lookups;
use App\Support\Tenant;

beforeEach(function () {
    $this->alpha = makeSchool('alpha');
    $this->bravo = makeSchool('bravo');
    $this->admin = staffIn($this->alpha, 'School administrator');
    $this->officer = staffIn($this->alpha, 'Admissions officer');
    $this->session = ['school_id' => $this->alpha->id];
});

it('shows the lists screen to people who can view settings', function () {
    $this->actingAs($this->admin)->withSession($this->session)->get('/settings/lists')->assertOk();
});

it('refuses the lists screen to people without settings access', function () {
    $this->actingAs($this->officer)->withSession($this->session)->get('/settings/lists')->assertForbidden();
});

it('saves a school list and it replaces the defaults for that school only', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/lists/lost_reason', ['items' => [
            ['key' => 'bus', 'label_en' => 'Bus route', 'label_ar' => 'خط الحافلة', 'is_active' => true],
            ['key' => 'fees', 'label_en' => 'Fees', 'label_ar' => 'الرسوم', 'is_active' => false],
        ]])->assertRedirect();

    Tenant::set($this->alpha);
    expect(collect(Lookups::options('lost_reason'))->pluck('key')->all())->toBe(['bus']);
    expect(collect(Lookups::options('lost_reason', onlyActive: false))->pluck('is_active', 'key')->all())
        ->toBe(['bus' => true, 'fees' => false]);
    Tenant::clear();

    Tenant::set($this->bravo);
    expect(collect(Lookups::options('lost_reason'))->pluck('key')->all())->toContain('fees');
    Tenant::clear();
});

it('refuses a list with no active choice, duplicate keys, or bad keys', function () {
    $url = '/settings/lists/lost_reason';
    $this->actingAs($this->admin)->withSession($this->session)
        ->post($url, ['items' => [['key' => 'bus', 'label_en' => 'Bus', 'is_active' => false]]])->assertStatus(422);
    $this->actingAs($this->admin)->withSession($this->session)
        ->post($url, ['items' => [
            ['key' => 'bus', 'label_en' => 'Bus', 'is_active' => true],
            ['key' => 'bus', 'label_en' => 'Bus again', 'is_active' => true],
        ]])->assertStatus(422);
    $this->actingAs($this->admin)->withSession($this->session)
        ->post($url, ['items' => [['key' => 'Bad Key!', 'label_en' => 'Bad', 'is_active' => true]]])->assertSessionHasErrors('items.0.key');
});

it('refuses to edit a list the app does not expose', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/lists/unknown_list', ['items' => [['key' => 'x', 'label_en' => 'X', 'is_active' => true]]])->assertNotFound();
});

it('refuses a save by someone who can only view', function () {
    $viewer = staffIn($this->alpha, 'Group administrator');
    $this->actingAs($viewer)->withSession($this->session)
        ->post('/settings/lists/lost_reason', ['items' => [['key' => 'bus', 'label_en' => 'Bus', 'is_active' => true]]])->assertForbidden();
    expect(LookupValue::where('list', 'lost_reason')->count())->toBe(0);
});
