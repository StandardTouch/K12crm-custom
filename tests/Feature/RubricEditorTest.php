<?php

use App\Models\Review;
use App\Models\Rubric;
use App\Services\Assessments;

beforeEach(function () {
    $this->school = makeSchool('rubric-a');
    $this->manager = staffIn($this->school, 'Admissions manager');
    $this->app1 = applicationIn($this->school, 'Under Review');
    $this->actingAs($this->manager)->withSession(['school_id' => $this->school->id]);
    $this->body = ['name' => 'R', 'pass_percent' => 60, 'criteria' => [['label' => 'A', 'max' => 10, 'weight' => 2], ['label' => 'B', 'max' => 5, 'weight' => 1]]];
    $this->post('/rubrics', $this->body)->assertSessionHasNoErrors();
    $this->rubric = inSchool($this->school, fn () => Rubric::first());
});

it('keeps criteria fixed once used, allows a rename and deactivates', function () {
    expect(collect($this->rubric->criteria)->pluck('key')->all())->toBe(['c1', 'c2']);
    inSchool($this->school, fn () => Review::create(['application_id' => $this->app1->id, 'reviewer_id' => $this->manager->id, 'rubric_id' => $this->rubric->id, 'scores' => [], 'total' => 0]));
    $changed = $this->body;
    $changed['criteria'][0]['max'] = 20;
    $this->post("/rubrics/{$this->rubric->id}", $changed)->assertSessionHasErrors('criteria');
    $this->post("/rubrics/{$this->rubric->id}", ['name' => 'Renamed'] + $this->body)->assertSessionHasNoErrors();
    $this->post("/rubrics/{$this->rubric->id}/toggle")->assertSessionHasNoErrors();
    inSchool($this->school, fn () => expect($this->rubric->fresh()->name)->toBe('Renamed')->and(Assessments::rubricFor($this->app1))->toBeNull());
});

it('refuses another school and users without reviews.edit', function () {
    $reviewer = staffIn($this->school, 'Admissions officer');
    $this->actingAs($reviewer)->withSession(['school_id' => $this->school->id])->post("/rubrics/{$this->rubric->id}/toggle")->assertForbidden();
    $other = makeSchool('rubric-b');
    $theirs = staffIn($other, 'Admissions manager');
    $this->actingAs($theirs)->withSession(['school_id' => $other->id]);
    $this->post("/rubrics/{$this->rubric->id}/toggle")->assertNotFound();
    $this->post("/rubrics/{$this->rubric->id}", $this->body)->assertNotFound();
});
