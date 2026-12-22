<?php

use App\Models\Grade;
use App\Models\SeatCapacity;

beforeEach(function () {
    $this->school = makeSchool('bulk-a');
    $this->admin = staffIn($this->school, 'School administrator');
    inSchool($this->school, fn () => Grade::create(['name' => 'Grade 4', 'sort_order' => 4]));
    $this->actingAs($this->admin)->withSession(['school_id' => $this->school->id]);
});

it('fills every cell, keeps existing ones with only_empty and copies a row', function () {
    $this->post('/seats/capacity/bulk', ['academic_year' => 2027, 'max_seats' => 10])->assertSessionHasNoErrors();
    $this->post('/seats/capacity/bulk', ['academic_year' => 2027, 'max_seats' => 30, 'only_empty' => true])->assertSessionHasNoErrors();
    [$from, $to] = inSchool($this->school, function () {
        expect(SeatCapacity::pluck('max_seats')->all())->toBe([10, 10]);
        [$a, $b] = Grade::orderBy('sort_order')->pluck('id')->all();
        SeatCapacity::where('grade_id', $a)->update(['max_seats' => 12]);

        return [$a, $b];
    });
    $this->post('/seats/capacity/copy-row', ['academic_year' => 2027, 'from_grade_id' => $from, 'to_grade_ids' => [$to]])->assertSessionHasNoErrors();
    inSchool($this->school, fn () => expect(SeatCapacity::where('grade_id', $to)->value('max_seats'))->toBe(12));
});

it('refuses another school grades and users without seats.edit', function () {
    $other = makeSchool('bulk-b');
    $foreign = inSchool($other, fn () => Grade::first()->id);
    $this->post('/seats/capacity/bulk', ['academic_year' => 2027, 'max_seats' => 5, 'grade_ids' => [$foreign]])->assertNotFound();
    $officer = staffIn($this->school, 'Admissions officer');
    $this->actingAs($officer)->withSession(['school_id' => $this->school->id])
        ->post('/seats/capacity/bulk', ['academic_year' => 2027, 'max_seats' => 5])->assertForbidden();
});
