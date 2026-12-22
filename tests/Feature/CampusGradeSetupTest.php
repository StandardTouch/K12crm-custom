<?php

use App\Models\Campus;
use App\Models\Grade;
use App\Models\SeatCapacity;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->school = makeSchool('alpha');
    $this->other = makeSchool('beta');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->as = fn ($user = null) => $this->actingAs($user ?? $this->admin)->withSession(['school_id' => $this->school->id]);
    $this->campus = inSchool($this->school, fn () => Campus::first());
    $this->grade = inSchool($this->school, fn () => Grade::first());
});

it('adds, renames and addresses a campus and refuses duplicates in the same school only', function () {
    ($this->as)()->post('/settings/campuses', ['name' => 'North'])->assertSessionHasNoErrors();
    $north = inSchool($this->school, fn () => Campus::where('name', 'North')->first());
    ($this->as)()->put("/settings/campuses/{$north->id}", ['name' => 'North 2', 'address' => 'Road 1'])->assertSessionHasNoErrors();
    expect($north->fresh()->address)->toBe('Road 1');
    ($this->as)()->post('/settings/campuses', ['name' => 'Main'])->assertSessionHasErrors('name');
});

it('refuses to delete the last campus and grade', function () {
    ($this->as)()->delete("/settings/campuses/{$this->campus->id}")->assertSessionHas('error');
    ($this->as)()->delete("/settings/grades/{$this->grade->id}")->assertSessionHas('error');
    expect(DB::table('campuses')->where('id', $this->campus->id)->exists())->toBeTrue()
        ->and(DB::table('grades')->where('id', $this->grade->id)->exists())->toBeTrue();
});

it('deletes an unused campus even when staff are assigned to it', function () {
    $campus = inSchool($this->school, fn () => Campus::create(['name' => 'Spare']));
    DB::table('campus_user')->insert(['school_id' => $this->school->id, 'campus_id' => $campus->id, 'user_id' => $this->admin->id]);

    ($this->as)()->delete("/settings/campuses/{$campus->id}")->assertSessionHas('success');
    expect(DB::table('campuses')->where('id', $campus->id)->exists())->toBeFalse();
});

it('refuses to delete a grade that has seats', function () {
    inSchool($this->school, function () {
        Grade::create(['name' => 'Grade 4', 'min_age' => 9, 'max_age' => 10, 'sort_order' => 4]);
        SeatCapacity::create(['campus_id' => $this->campus->id, 'grade_id' => $this->grade->id, 'academic_year' => '2027', 'max_seats' => 10]);
    });

    ($this->as)()->delete("/settings/grades/{$this->grade->id}")->assertSessionHas('error');
    expect(DB::table('grades')->where('id', $this->grade->id)->exists())->toBeTrue();
});

it('adds and edits a grade and checks the ages', function () {
    ($this->as)()->post('/settings/grades', ['name' => 'Grade 4', 'min_age' => 9, 'max_age' => 10])->assertSessionHasNoErrors();
    expect(inSchool($this->school, fn () => Grade::where('name', 'Grade 4')->value('sort_order')))->toBe(4);
    ($this->as)()->put("/settings/grades/{$this->grade->id}", ['name' => 'Grade 3', 'min_age' => 9, 'max_age' => 8])->assertSessionHasErrors('max_age');
});

it('gives 404 on another school\'s campus and grade', function () {
    $campus = inSchool($this->other, fn () => Campus::first());
    $grade = inSchool($this->other, fn () => Grade::first());

    ($this->as)()->put("/settings/campuses/{$campus->id}", ['name' => 'X'])->assertNotFound();
    ($this->as)()->delete("/settings/campuses/{$campus->id}")->assertNotFound();
    ($this->as)()->put("/settings/grades/{$grade->id}", ['name' => 'X', 'min_age' => 5, 'max_age' => 6])->assertNotFound();
    ($this->as)()->delete("/settings/grades/{$grade->id}")->assertNotFound();
});

it('refuses an admissions officer and marks the campuses step done without names', function () {
    $officer = staffIn($this->school, 'Admissions officer');
    ($this->as)($officer)->post('/settings/campuses', ['name' => 'Z'])->assertForbidden();
    ($this->as)($officer)->post('/settings/grades', ['name' => 'Z', 'min_age' => 5, 'max_age' => 6])->assertForbidden();

    ($this->as)()->post('/settings/setup/campuses')->assertSessionHasNoErrors();
    expect($this->school->fresh()->setting('setup.campuses'))->toBeTrue();
});
