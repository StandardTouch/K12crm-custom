<?php

use App\Models\DocumentType;
use App\Services\RegistrationChecklist;

beforeEach(function () {
    $this->school = makeSchool('check-a');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->app1 = applicationIn($this->school, 'Offer Accepted', ['checklist' => ['Emirates ID or Iqama' => true]]);
    $this->actingAs($this->admin)->withSession(['school_id' => $this->school->id]);
});

it('counts old label ticks and clears them when unticked by key', function () {
    inSchool($this->school, fn () => expect(collect(RegistrationChecklist::forApplication($this->app1))->firstWhere('key', 'national_id')['done'])->toBeTrue());
    $this->post("/applications/{$this->app1->id}/checklist", ['item' => 'national_id', 'done' => false])->assertSessionHasNoErrors();
    inSchool($this->school, fn () => expect(collect(RegistrationChecklist::forApplication($this->app1->fresh()))->firstWhere('key', 'national_id')['done'])->toBeFalse());
    $this->post("/applications/{$this->app1->id}/checklist", ['item' => 'nope', 'done' => true])->assertSessionHasErrors('item');
});

it('saves a bilingual list for this school only', function () {
    $this->post('/settings/registration-checklist', ['items' => [['label_en' => 'Fee form', 'label_ar' => 'نموذج الرسوم', 'required' => true]]])->assertSessionHasNoErrors();
    $this->school->refresh();
    inSchool($this->school, function () {
        app()->setLocale('ar');
        expect(RegistrationChecklist::forApplication($this->app1)[0]['label'])->toBe('نموذج الرسوم');
        app()->setLocale('en');
    });
    $other = makeSchool('check-b');
    inSchool($other, fn () => expect(RegistrationChecklist::items())->toHaveCount(5));
});

it('refuses another school document type and staff without settings.edit', function () {
    $other = makeSchool('check-c');
    $type = inSchool($other, fn () => DocumentType::create(['name' => 'Foreign']));
    $this->post('/settings/registration-checklist', ['items' => [['label_en' => 'X', 'document_type_id' => $type->id]]])->assertNotFound();
    $officer = staffIn($this->school, 'Admissions officer');
    $this->actingAs($officer)->withSession(['school_id' => $this->school->id]);
    $this->get('/settings/registration-checklist')->assertForbidden();
    $this->post('/settings/registration-checklist', ['items' => [['label_en' => 'X']]])->assertForbidden();
});
