<?php

use App\Models\DepositRule;
use App\Models\EducationGroup;
use App\Models\Invoice;
use App\Models\PlatformAuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->school = makeSchool('alpha');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->super = User::create(['name' => 'Root', 'email' => 'root@platform.test', 'password' => Str::random(20), 'is_super_admin' => true]);
    $this->data = ['vat_percent' => 7.5, 'timezone' => 'Asia/Muscat', 'default_locale' => 'ar'];
    $this->save = fn ($user, array $extra = [], array $session = []) => $this->actingAs($user)
        ->withSession($session + ['school_id' => $this->school->id])->post('/settings/localisation', $extra + $this->data);
    $this->support = fn () => ['support_school_id' => $this->school->id, 'support_expires_at' => now()->addHour()->timestamp, 'support_reason' => 'Testing'];
});

it('lets a school administrator change VAT, time zone and language, and records it', function () {
    ($this->save)($this->admin)->assertSessionHasNoErrors();
    $s = $this->school->fresh();

    expect($s->vat_basis_points)->toBe(750)->and($s->timezone)->toBe('Asia/Muscat')->and($s->default_locale)->toBe('ar')
        ->and($s->setting('setup.localisation'))->toBeTrue()
        ->and(PlatformAuditLog::where('action', 'school.localisation')->where('school_id', $s->id)->exists())->toBeTrue();
});

it('rejects bad values', function () {
    ($this->save)($this->admin, ['timezone' => 'Mars/Base', 'default_locale' => 'fr', 'vat_percent' => 31])
        ->assertSessionHasErrors(['timezone', 'default_locale', 'vat_percent']);
    ($this->save)($this->admin, ['currency' => 'USD'])->assertSessionHasErrors('currency');
});

it('does not let a school administrator change the currency', function () {
    ($this->save)($this->admin, ['currency' => 'OMR'])->assertSessionHas('error');
    expect($this->school->fresh()->currency)->toBe('AED');
});

it('lets support mode change the currency only before money rows exist', function () {
    ($this->save)($this->super, ['currency' => 'omr'], ($this->support)())->assertSessionHasNoErrors();
    expect($this->school->fresh()->currency)->toBe('OMR');

    inSchool($this->school, fn () => DepositRule::create(['amount_minor' => 1000, 'refundable' => true]));
    ($this->save)($this->super, ['currency' => 'SAR'], ($this->support)())->assertSessionHas('error');
    expect($this->school->fresh()->currency)->toBe('OMR');
});

it('refuses a super admin outside support mode', function () {
    ($this->save)($this->super, ['currency' => 'OMR']);
    expect($this->school->fresh()->currency)->toBe('AED');
});

it('does not let an admissions manager change localisation', function () {
    ($this->save)(staffIn($this->school, 'Admissions manager'))->assertForbidden();
});

it('checks the currency at school creation', function () {
    $group = EducationGroup::first();
    $payload = ['education_group_id' => $group->id, 'name' => 'New One', 'country_choice' => 'OM', 'city' => 'Muscat', 'admin_name' => 'A', 'admin_email' => 'a@new.test'];

    $this->actingAs($this->super)->post('/platform/schools', $payload + ['currency' => 'XYZ'])->assertSessionHasErrors('currency');
    $this->actingAs($this->super)->post('/platform/schools', $payload + ['currency' => 'omr'])->assertSessionHasNoErrors();
    expect(DB::table('schools')->where('name', 'New One')->value('currency'))->toBe('OMR');
});
