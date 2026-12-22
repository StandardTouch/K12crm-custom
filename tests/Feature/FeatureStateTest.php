<?php

beforeEach(function () {
    $this->school = makeSchool('alpha');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->as = fn ($user) => $this->actingAs($user)->withSession(['school_id' => $this->school->id]);
});

it('shows every AI and channel feature off for a new school', function () {
    ($this->as)($this->admin)->get('/settings')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Settings/General')
        ->where('features', fn ($f) => collect($f)->whereNotIn('key', ['crm'])->every(fn ($i) => $i['on'] === false)));
});

it('sends no hard-coded flags or placeholder custom fields', function () {
    foreach (['/settings', '/settings/setup', '/settings/ai'] as $url) {
        ($this->as)($this->admin)->get($url)->assertInertia(fn ($page) => $page->missing('featureFlags')->missing('customFields'));
    }
});

it('shows the AI engine and assistant on after they are saved', function () {
    ($this->as)($this->admin)->post('/settings/ai', ['enabled' => true, 'provider' => 'anthropic', 'features' => ['kb_assistant' => true]])->assertSessionHasNoErrors();

    ($this->as)($this->admin)->get('/settings')->assertInertia(fn ($page) => $page->where('features', fn ($f) => collect($f)->keyBy('key')['ai_engine']['on'] && collect($f)->keyBy('key')['ai_assistant']['on']));
});

it('starts with no custom fields and saves them without touching other sis settings', function () {
    $this->school->update(['settings' => ['sis' => ['other' => 'kept']]]);
    ($this->as)($this->admin)->get('/settings/custom-fields')->assertInertia(fn ($page) => $page->component('Settings/CustomFields')->where('fields', []));

    ($this->as)($this->admin)->post('/settings/custom-fields', ['fields' => [['key' => 'house', 'label_en' => 'House', 'label_ar' => null, 'type' => 'select', 'options' => ['Red', 'Blue']]]])
        ->assertSessionHasNoErrors();

    expect($this->school->fresh()->setting('sis.custom_fields')[0]['key'])->toBe('house')
        ->and($this->school->fresh()->setting('sis.other'))->toBe('kept');
});

it('rejects a bad custom field key', function () {
    ($this->as)($this->admin)->post('/settings/custom-fields', ['fields' => [['key' => 'Bad Key', 'label_en' => 'X', 'type' => 'text']]])
        ->assertSessionHasErrors('fields.0.key');
});

it('does not let an admissions officer save custom fields', function () {
    ($this->as)(staffIn($this->school, 'Admissions officer'))->post('/settings/custom-fields', ['fields' => []])->assertForbidden();
});
