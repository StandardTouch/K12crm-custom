<?php

use App\Services\PhoneMenu;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->school = makeSchool('phonemenu');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->reviewer = staffIn($this->school, 'Academic reviewer', 'rev@phonemenu.test');
    $this->session = ['school_id' => $this->school->id];
    $this->valid = [
        'languages' => ['en', 'ar'],
        'greeting' => ['en' => 'Welcome to Al-Basma.', 'ar' => 'مرحبًا بكم في البسمة.'],
        'options' => [
            ['key' => '1', 'label' => 'Admissions', 'target' => 'Admissions queue', 'department' => 'Admissions'],
            ['key' => '2', 'label' => 'Fees', 'target' => 'Finance officers', 'department' => ''],
        ],
        'hours' => ['start' => '08:00', 'end' => '16:00', 'days' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri']],
        'after_hours' => ['route' => 'ai_voice', 'number' => null],
    ];
});

it('saves a valid menu and shows it back', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/telephony/phone-menu', $this->valid)->assertRedirect();

    Tenant::set($this->school);
    $menu = PhoneMenu::current();
    Tenant::clear();

    expect($menu['options'])->toHaveCount(2)
        ->and($menu['after_hours']['route'])->toBe('ai_voice')
        ->and($menu['languages'])->toBe(['en', 'ar']);

    $this->actingAs($this->admin)->withSession($this->session)
        ->get('/settings/telephony/phone-menu')->assertOk();
});

it('refuses a repeated digit, a missing target, a bad time and a number route with no number', function () {
    $bad = $this->valid;
    $bad['options'][1]['key'] = '1';
    $bad['options'][0]['target'] = '';
    $bad['hours'] = ['start' => '16:00', 'end' => '08:00', 'days' => ['Mon']];
    $bad['after_hours'] = ['route' => 'number', 'number' => ''];

    try {
        PhoneMenu::sanitise($bad);
        $this->fail('Expected validation to fail');
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toContain('options.1.key', 'options.0.target', 'hours.end', 'after_hours.number');
    }
});

it('needs telephony.manage', function () {
    $this->actingAs($this->reviewer)->withSession($this->session)
        ->post('/settings/telephony/phone-menu', $this->valid)->assertForbidden();
    $this->actingAs($this->reviewer)->withSession($this->session)
        ->get('/settings/telephony/phone-menu')->assertForbidden();
});

it('works out working hours in the school time zone and writes a config sheet', function () {
    Tenant::set($this->school);
    $menu = PhoneMenu::sanitise($this->valid);
    // Asia/Dubai is UTC+4. 10:00 Dubai on a Monday is 06:00 UTC.
    expect(PhoneMenu::inHours($menu, Carbon::parse('2027-01-11 06:00', 'UTC')))->toBeTrue()
        ->and(PhoneMenu::inHours($menu, Carbon::parse('2027-01-11 13:30', 'UTC')))->toBeFalse()
        ->and(PhoneMenu::inHours($menu, Carbon::parse('2027-01-09 06:00', 'UTC')))->toBeFalse();

    $sheet = PhoneMenu::sheet($menu);
    expect($sheet)->toContain('1 - Admissions -> Admissions queue (Admissions)')
        ->and($sheet)->toContain('After hours: ai_voice');
    Tenant::clear();
});
