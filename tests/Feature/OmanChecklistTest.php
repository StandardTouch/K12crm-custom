<?php

use App\Http\Controllers\FormController;
use App\Models\Application;
use App\Models\DocumentType;
use App\Models\EducationGroup;
use App\Models\User;
use App\Services\SchoolSetup;
use App\Support\Countries;

function omanApplication(string $slug): array
{
    $school = makeSchool($slug);
    $school->update(['country' => 'OM', 'currency' => 'OMR', 'timezone' => 'Asia/Muscat']);
    $school = $school->fresh();
    [$family, , $student] = familyIn($school);
    $app = inSchool($school, fn () => Application::create([
        'ref_no' => 'APP-'.$slug, 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => \App\Models\Campus::first()->id, 'grade_id' => \App\Models\Grade::first()->id,
        'academic_year' => 2027, 'stage' => 'Registration Pending', 'checklist' => ['Birth certificate' => true],
    ]));

    return [$school, $app];
}

it('shows the Omani checklist, reads old ticks and validates keys', function () {
    [$school, $app] = omanApplication('muscat');
    $manager = staffIn($school, 'Admissions manager');
    $as = fn () => $this->actingAs($manager)->withSession(['school_id' => $school->id]);

    $as()->get("/applications/{$app->id}")->assertOk()->assertInertia(fn ($page) => $page
        ->where('regulator', 'moe_om')
        ->where('app.checklist', function ($list) {
            $list = collect($list);
            $labels = $list->pluck('label')->implode(' ');

            return $list->pluck('item')->all() === Countries::checklistKeys('OM')
                && str_contains($labels, 'Civil ID') && ! str_contains($labels, 'Emirates') && ! str_contains($labels, 'Iqama')
                && $list->firstWhere('item', 'birth_certificate')['done'] === true;
        }));

    $as()->post("/applications/{$app->id}/checklist", ['item' => 'emirates_id', 'done' => true])->assertSessionHasErrors('item');
    $as()->post("/applications/{$app->id}/checklist", ['item' => 'id_card', 'done' => true])->assertSessionHasNoErrors();
    expect(Application::withoutGlobalScopes()->find($app->id)->checklist['id_card'])->toBeTrue();
});

it('does not show another school its application', function () {
    [$a] = omanApplication('muscat');
    [, $other] = omanApplication('salalah');

    $this->actingAs(staffIn($a, 'Admissions manager'))->withSession(['school_id' => $a->id])
        ->get("/applications/{$other->id}")->assertNotFound();
});

it('builds the parent template for the country', function () {
    [$school] = omanApplication('muscat');
    $steps = collect(inSchool($school, fn () => FormController::templateFor('parent'))['steps']);
    $fields = $steps->flatMap(fn ($s) => $s['fields'])->keyBy('key');

    expect($fields['nationality']['type'])->toBe('country')
        ->and($fields['national_id']['label'])->toBe(__('country_pack.id_field.OM'))
        ->and($steps->pluck('id'))->toContain('guardian', 'declaration')
        ->and($fields['declaration'])->toMatchArray(['type' => 'checkbox', 'required' => true]);
});

it('seeds the country document types for a new school', function () {
    $group = EducationGroup::create(['name' => 'Pack group', 'is_demo' => false]);
    $user = User::create(['name' => 'Maker', 'email' => 'pack@standardtouch.test', 'password' => bcrypt('x')]);
    foreach (\App\Support\Access::allPermissions() as $name) {
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }

    $school = SchoolSetup::create(['name' => 'Muscat Test', 'country' => 'OM', 'city' => 'Muscat'], $group, $user);
    $types = inSchool($school, fn () => DocumentType::get());

    expect($types)->toHaveCount(6)
        ->and($types->pluck('name')->implode(' '))->not->toContain('Emirates')->not->toContain('Iqama')
        ->and($types->firstWhere('name', __('country_pack.id_card.OM', [], 'ar'))->is_confidential)->toBeTrue();
});

it('no longer names KHDA on the enrol button', function () {
    $json = json_decode(file_get_contents(resource_path('js/lang/en/admissions.json')), true);

    expect($json['admissions']['show']['markEnrolled'])->not->toContain('KHDA');
});
