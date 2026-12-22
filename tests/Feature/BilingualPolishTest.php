<?php

use App\Http\Controllers\FormController;
use App\Models\ApplicationForm;
use App\Services\Sis\CommentDrafts;
use App\Support\LineText;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('bilingual');
    $this->admin = staffIn($this->school, 'Forms designer');
    $this->session = ['school_id' => $this->school->id];
});

it('numbers the first publish as version 1 and starts version 2 after an edit', function () {
    $act = fn () => $this->actingAs($this->admin)->withSession($this->session);
    $schema = ['steps' => [['id' => 's1', 'title' => 'Child', 'title_ar' => 'الطفل', 'fields' => [
        ['key' => 'name', 'label' => 'Name', 'label_ar' => 'الاسم', 'type' => 'select', 'options' => ['Yes'], 'options_ar' => ['نعم']],
    ]]]];

    $act()->post('/forms', ['name' => 'F', 'audience' => 'parent', 'from' => 'blank'])->assertRedirect();
    Tenant::set($this->school);
    $form = ApplicationForm::latest('id')->first();
    $act()->put("/forms/{$form->id}", ['schema' => $schema])->assertSessionHasNoErrors();
    $act()->put("/forms/{$form->id}", ['schema' => $schema]);
    $act()->post("/forms/{$form->id}/publish")->assertSessionHas('success', 'Published as version 1.');
    expect($form->fresh()->version)->toBe(1)->and($form->fresh()->schema)->toEqual($schema);

    $act()->put("/forms/{$form->id}", ['schema' => $schema]);
    expect($form->fresh()->version)->toBe(2)->and($form->fresh()->status)->toBe('draft');
});

it('rejects more Arabic options than English options', function () {
    Tenant::set($this->school);
    $form = ApplicationForm::create(['name' => 'F', 'audience' => 'parent', 'status' => 'draft', 'version' => 1, 'schema' => ['steps' => []]]);
    $this->actingAs($this->admin)->withSession($this->session)->put("/forms/{$form->id}", ['schema' => ['steps' => [['title' => 'S', 'fields' => [
        ['key' => 'a', 'label' => 'A', 'type' => 'select', 'options' => ['Yes'], 'options_ar' => ['نعم', 'لا']],
    ]]]]])->assertSessionHasErrors('schema');
});

it('keeps stored values in English in the parent template', function () {
    Tenant::set($this->school);
    $fields = collect(FormController::templateFor('parent')['steps'])->flatMap->fields->keyBy('key');
    expect($fields['has_sibling']['options'])->toBe(['Yes', 'No'])
        ->and($fields['has_sibling']['options_ar'][0])->toBe('نعم')
        ->and($fields['sibling_name']['condition']['equals'])->toBe('Yes');
});

it('translates system invoice lines and fallback comments for display', function () {
    app()->setLocale('ar');
    expect(LineText::show('Deposit credit'))->toBe('خصم العربون')
        ->and(LineText::show('Books'))->toBe('Books');
    $drafts = CommentDrafts::fallback(['first_name' => 'Mariam', 'subject' => 'Maths', 'band' => null], 'رياضيات', 'Female');
    expect($drafts['en'])->toBe('Mariam is working on Maths.')
        ->and($drafts['ar'])->toContain('تعمل')->toContain('رياضيات');
});

it('lets the visitor choose the language of a public page and records it', function () {
    Tenant::clear();
    $this->school->update(['default_locale' => 'ar']);
    $this->get("/s/{$this->school->slug}/apply")->assertInertia(fn ($p) => $p->where('locale', 'ar'));
    $this->withSession(['locale' => 'en'])->get("/s/{$this->school->slug}/apply")->assertInertia(fn ($p) => $p->where('locale', 'en'));
    $this->withSession(['locale' => 'ar'])->post("/s/{$this->school->slug}/apply", [
        'parent_name' => 'P', 'child_name' => 'C', 'email' => 'p@example.test', 'consent' => true,
    ])->assertSessionHasNoErrors();
    Tenant::set($this->school);
    expect(\App\Models\Inquiry::latest('id')->first()->language)->toBe('ar');
});
