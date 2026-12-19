<?php

use App\Models\Curriculum;
use App\Models\Grade;
use App\Services\Curricula;
use App\Support\Tenant;
use Carbon\Carbon;

beforeEach(function () {
    $this->alpha = makeSchool('alpha');
    $this->bravo = makeSchool('bravo');
    $this->admin = staffIn($this->alpha, 'School administrator');
    $this->officer = staffIn($this->alpha, 'Admissions officer');
    $this->session = ['school_id' => $this->alpha->id];
});

it('uses 1 September as the cut-off when a grade has no curriculum', function () {
    Tenant::set($this->alpha);
    $grade = Grade::create(['name' => 'KG1', 'sort_order' => 1, 'min_age' => 4, 'max_age' => 5]);
    expect(Curricula::cutoffFor($grade, 2027)->format('Y-m-d'))->toBe('2027-09-01');
    Tenant::clear();
});

it('counts age on the grade\'s curriculum cut-off', function () {
    Tenant::set($this->alpha);
    $cbse = Curriculum::create(['key' => 'cbse', 'name_en' => 'CBSE', 'cutoff_month' => 4, 'cutoff_day' => 1, 'is_active' => true]);
    $grade = Grade::create(['name' => 'KG1', 'sort_order' => 1, 'min_age' => 4, 'max_age' => 5, 'curriculum_id' => $cbse->id]);
    $dob = Carbon::create(2022, 6, 1); // 3 on 1 April 2026, 4 on 1 April 2027, 5 on 1 April 2028.

    expect(Curricula::cutoffFor($grade, 2026)->format('Y-m-d'))->toBe('2026-04-01');
    expect(Curricula::ageAtCutoff($dob, $grade, 2026))->toBe(3);
    expect(Curricula::fitsGrade($dob, $grade, 2026))->toBeFalse();
    expect(Curricula::fitsGrade($dob, $grade, 2027))->toBeTrue();
    Tenant::clear();
});

it('seeds the presets once per school', function () {
    Tenant::set($this->alpha);
    Curricula::seedPresets();
    Curricula::seedPresets();
    expect(Curriculum::count())->toBe(count(Curricula::PRESETS));
    Tenant::clear();

    Tenant::set($this->bravo);
    expect(Curriculum::count())->toBe(0);
    Tenant::clear();
});

it('shows and saves curricula to a school administrator only', function () {
    Tenant::set($this->alpha);
    Curricula::seedPresets();
    $ib = Curriculum::where('key', 'ib')->first();
    Tenant::clear();

    $this->actingAs($this->officer)->withSession($this->session)->get('/settings/curricula')->assertForbidden();
    $this->actingAs($this->admin)->withSession($this->session)->get('/settings/curricula')->assertOk();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/curricula', ['curricula' => [
            ['id' => $ib->id, 'name_en' => 'IB', 'name_ar' => 'IB', 'cutoff_month' => 8, 'cutoff_day' => 31, 'is_active' => true],
        ]])->assertRedirect();

    Tenant::set($this->alpha);
    expect(Curriculum::find($ib->id))->cutoff_month->toBe(8)->cutoff_day->toBe(31);
    Tenant::clear();
});

it('refuses a cut-off date that does not exist', function () {
    Tenant::set($this->alpha);
    Curricula::seedPresets();
    $ib = Curriculum::where('key', 'ib')->first();
    Tenant::clear();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/curricula', ['curricula' => [
            ['id' => $ib->id, 'name_en' => 'IB', 'cutoff_month' => 2, 'cutoff_day' => 31, 'is_active' => true],
        ]])->assertStatus(422);
});

it('will not change another school\'s curriculum', function () {
    Tenant::set($this->bravo);
    Curricula::seedPresets();
    $foreign = Curriculum::where('key', 'ib')->first();
    Tenant::clear();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/curricula', ['curricula' => [
            ['id' => $foreign->id, 'name_en' => 'Hacked', 'cutoff_month' => 8, 'cutoff_day' => 1, 'is_active' => true],
        ]])->assertNotFound();
});
