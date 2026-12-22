<?php

use App\Models\ApplicationForm;
use App\Models\FeeItem;
use App\Services\GoLive;

beforeEach(function () {
    $this->school = makeSchool('alpha');
    $this->checks = fn () => collect(inSchool($this->school, fn () => GoLive::checks($this->school->fresh())))->keyBy('key');
});

it('lists the CRM checks in order and adds SIS checks only when SIS is on', function () {
    expect(($this->checks)()->keys()->all())->toBe(['profile', 'localisation', 'campuses', 'grades', 'staff', 'form', 'seats', 'sections', 'fees', 'messages']);

    $this->school->forceFill(['sis_enabled' => true])->save();
    expect(($this->checks)()->keys()->all())->toContain('academic_year', 'grading_periods', 'structure');
});

it('counts only this school\'s rows', function () {
    $other = makeSchool('beta');
    inSchool($other, fn () => FeeItem::create(['name' => 'Tuition', 'amount_minor' => 5000]));

    expect(($this->checks)()['fees']['done'])->toBeFalse();
});

it('marks the form done once a parent form is published', function () {
    inSchool($this->school, fn () => ApplicationForm::create(['name' => 'Apply', 'audience' => 'parent', 'status' => 'published', 'schema' => []]));

    expect(($this->checks)()['form']['done'])->toBeTrue();
});

it('sends only open checks to the dashboard and translates labels', function () {
    $admin = staffIn($this->school, 'School administrator');
    $this->actingAs($admin)->withSession(['school_id' => $this->school->id])->get('/?admissions=1')
        ->assertInertia(fn ($page) => $page->where('setup', fn ($s) => collect($s)->every(fn ($c) => ! $c['done'] && $c['href'] !== '') && ! collect($s)->pluck('key')->contains('campuses')));

    app()->setLocale('ar');
    expect(($this->checks)()['campuses']['label'])->toBe(__('settings.golive.campuses', [], 'ar'))->not->toContain('campus');
});
