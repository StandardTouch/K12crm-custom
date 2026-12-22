<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Support\Tenant;
use App\Support\YearLabel;

beforeEach(function () {
    $this->school = makeSchool('years');
    $this->admin = staffIn($this->school, 'School administrator');
    [$family, , $student] = familyIn($this->school);
    $this->app_ = inSchool($this->school, fn () => Application::create([
        'ref_no' => 'APP-Y', 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => 2027, 'stage' => 'Under Review',
    ]));
    $this->as = fn () => $this->actingAs($this->admin)->withSession(['school_id' => $this->school->id]);
    $this->save = fn (array $data) => ($this->as)()->post('/settings/localisation', $data + [
        'vat_percent' => 5, 'timezone' => 'Asia/Dubai', 'default_locale' => 'en',
    ]);
});

it('shows the single year until the school picks both', function () {
    ($this->as)()->get("/applications/{$this->app_->id}")->assertInertia(fn ($p) => $p->where('app.year', '2027')->where('school.yearFormat', 'single'));

    ($this->save)(['year_format' => 'span'])->assertSessionHasNoErrors();
    ($this->as)()->get("/applications/{$this->app_->id}")->assertInertia(fn ($p) => $p->where('app.year', '2027-2028')->where('school.yearFormat', 'span'));

    // A save without the field keeps the choice.
    ($this->save)([])->assertSessionHasNoErrors();
    expect(YearLabel::formatOf($this->school->fresh()))->toBe('span');
});

it('rejects an unknown format and keeps the order in Arabic', function () {
    ($this->save)(['year_format' => 'other'])->assertSessionHasErrors('year_format');
    $this->school->update(['settings' => ['admissions' => ['year_format' => 'span']]]);
    Tenant::set($this->school);

    expect(YearLabel::format(2027, arabic: true))->toBe("\u{200E}2027-2028")
        ->and(YearLabel::format(null))->toBe('');
});

it('takes the choice when the school is created', function () {
    $this->actingAs(\App\Models\User::factory()->create(['is_super_admin' => true]));
    $group = \App\Models\EducationGroup::create(['name' => 'Year group']);
    $body = fn (string $name, array $extra = []) => [
        'name' => $name, 'education_group_id' => $group->id, 'country_choice' => 'AE', 'city' => 'Dubai',
        'admin_name' => 'Head', 'admin_email' => \Illuminate\Support\Str::slug($name).'@example.com',
    ] + $extra;

    $this->post('/platform/schools', $body('Span School', ['year_format' => 'span']))->assertRedirect('/platform/schools');
    $this->post('/platform/schools', $body('Single School'))->assertRedirect('/platform/schools');

    expect(YearLabel::formatOf(\App\Models\School::where('name', 'Span School')->sole()))->toBe('span')
        ->and(YearLabel::formatOf(\App\Models\School::where('name', 'Single School')->sole()))->toBe('single');
});
