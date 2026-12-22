<?php

use App\Models\AdmissionStage;
use App\Models\Inquiry;
use App\Services\AdmissionStages;

beforeEach(function () {
    $this->school = makeSchool('labels-a');
    $this->officer = staffIn($this->school, 'Admissions officer');
});

it('returns no status label until the school renames the matching stage', function () {
    inSchool($this->school, function () {
        AdmissionStages::ensure();
        expect(Inquiry::statusLabels()['Tour Booked'])->toBeNull()->and(Inquiry::statusLabels()['Lost'])->toBeNull();
        AdmissionStage::where('key', 'School Visit Booked')->update(['label_en' => 'Campus tour']);
        expect(Inquiry::statusLabels()['Tour Booked'])->toBe('Campus tour');
    });
});

it('pages the inquiry list at 50 and keeps other schools out', function () {
    $other = makeSchool('labels-b');
    inquiryIn($other, ['child_name' => 'Other Child']);
    for ($i = 0; $i < 60; $i++) {
        inquiryIn($this->school, ['child_name' => 'Kid '.$i]);
    }
    $this->actingAs($this->officer)->withSession(['school_id' => $this->school->id]);
    $first = $this->get('/inquiries')->viewData('page')['props']['inquiries'];
    expect($first['data'])->toHaveCount(50)->and($first['total'])->toBe(60);
    $second = $this->get('/inquiries?page=2')->viewData('page')['props']['inquiries'];
    expect($second['data'])->toHaveCount(10)->and(collect($second['data'])->pluck('child'))->not->toContain('Other Child');
});
