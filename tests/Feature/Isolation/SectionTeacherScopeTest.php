<?php

use App\Models\Campus;
use App\Models\Grade;
use App\Models\Section;
use App\Models\User;

beforeEach(function () {
    $this->a = makeSchool('sec-scope-a');
    $this->b = makeSchool('sec-scope-b');
    $this->admin = staffIn($this->a, 'School administrator', 'admin@sec-scope-a.test');
    $this->alphaTeacher = staffIn($this->a, 'Homeroom teacher', 'teacher@sec-scope-a.test');
    $this->alphaTeacher->update(['name' => 'Alpha Teacher']);

    $this->bravoTeacher = staffIn($this->b, 'Homeroom teacher', 'teacher@sec-scope-b.test');
    $this->bravoTeacher->update(['name' => 'Bravo Staff']);

    $this->kid = staffIn($this->a, 'Student', 'kid@sec-scope-a.test');
    $this->kid->update(['name' => 'Kid Student']);

    $this->root = User::create(['name' => 'Root', 'email' => 'root@sec-scope.test', 'password' => bcrypt('secret'), 'is_super_admin' => true]);
    $this->root->schools()->attach($this->a->id);

    $this->session = ['school_id' => $this->a->id];

    $this->aCampus = inSchool($this->a, fn () => Campus::query()->value('id'));
    $this->aGrade = inSchool($this->a, fn () => Grade::query()->value('id'));
    $this->bCampus = inSchool($this->b, fn () => Campus::query()->value('id'));
    $this->bGrade = inSchool($this->b, fn () => Grade::query()->value('id'));
});

function sectionPayload(array $overrides = []): array
{
    return array_merge(['academic_year' => 2027, 'name' => 'Z', 'max_seats' => 10], $overrides);
}

it('lists only this school\'s staff as section teachers', function () {
    $response = $this->actingAs($this->admin)->withSession($this->session)->get('/seats/sections');

    $response->assertOk();
    $names = collect($response->viewData('page')['props']['teachers'])->pluck('name')->all();

    expect($names)->toContain('Alpha Teacher', 'School administrator')
        ->and($names)->not->toContain('Bravo Staff', 'Root', 'Kid Student');
});

it('refuses another school\'s campus, grade or teacher when creating a section', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/seats/sections', sectionPayload([
            'campus_id' => $this->bCampus, 'grade_id' => $this->bGrade, 'teacher_id' => $this->bravoTeacher->id,
        ]))
        ->assertSessionHasErrors(['campus_id', 'grade_id', 'teacher_id']);

    expect(Section::withoutGlobalScopes()->where('school_id', $this->a->id)->count())->toBe(0);
    expect(Section::withoutGlobalScopes()->where('school_id', $this->b->id)->count())->toBe(0);
});

it('refuses a teacher from another school, or a student, when updating a section', function () {
    $section = inSchool($this->a, fn () => Section::create([
        'campus_id' => $this->aCampus, 'grade_id' => $this->aGrade, 'academic_year' => 2027, 'name' => 'Q', 'max_seats' => 10,
    ]));

    $this->actingAs($this->admin)->withSession($this->session)
        ->patch('/seats/sections/'.$section->id, ['max_seats' => 10, 'teacher_id' => $this->bravoTeacher->id])
        ->assertSessionHasErrors('teacher_id');

    $this->actingAs($this->admin)->withSession($this->session)
        ->patch('/seats/sections/'.$section->id, ['max_seats' => 10, 'teacher_id' => $this->kid->id])
        ->assertSessionHasErrors('teacher_id');

    expect($section->fresh()->teacher_id)->toBeNull();
});

it('sends flash messages from the seats translation keys', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/seats/sections', sectionPayload(['campus_id' => $this->aCampus, 'grade_id' => $this->aGrade, 'name' => 'Lang']))
        ->assertSessionHas('success', __('seats.section_added'));
});

it('returns the Arabic duplicate-name message when the request is in Arabic', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/seats/sections', sectionPayload(['campus_id' => $this->aCampus, 'grade_id' => $this->aGrade, 'name' => 'Dup']));

    app()->setLocale('ar');
    $expected = __('seats.section_exists');
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/seats/sections', sectionPayload(['campus_id' => $this->aCampus, 'grade_id' => $this->aGrade, 'name' => 'Dup']))
        ->assertSessionHasErrors(['name' => $expected]);
    app()->setLocale('en');

    expect($expected)->not->toBe(__('seats.section_exists', [], 'en'))
        ->and($expected)->toContain('شعبة');
});
