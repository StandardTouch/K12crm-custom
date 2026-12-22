<?php

it('pages and filters applications on the server, this school only', function () {
    $school = makeSchool('page-a');
    $staff = staffIn($school, 'Admissions manager');
    applicationIn(makeSchool('page-b'), 'Under Review', ['ref_no' => 'APP-FOREIGN']);
    for ($i = 0; $i < 51; $i++) {
        applicationIn($school, 'Application Started', ['ref_no' => 'APP-P'.$i]);
    }
    applicationIn($school, 'Under Review', ['ref_no' => 'APP-REVIEW']);
    $this->actingAs($staff)->withSession(['school_id' => $school->id]);

    $all = $this->get('/applications')->viewData('page')['props']['applications'];
    expect($all['total'])->toBe(52)->and($all['data'])->toHaveCount(50);
    expect($this->get('/applications?stage=Under+Review')->viewData('page')['props']['applications']['total'])->toBe(1);
    expect($this->get('/applications?search=APP-FOREIGN')->viewData('page')['props']['applications']['total'])->toBe(0);
});

it('reports the inquiry total above the board cap', function () {
    $school = makeSchool('page-c');
    $staff = staffIn($school, 'Admissions manager');
    inquiryIn($school);
    $this->actingAs($staff)->withSession(['school_id' => $school->id]);
    expect($this->get('/pipeline')->viewData('page')['props']['inquiryTotal'])->toBe(1);
});
