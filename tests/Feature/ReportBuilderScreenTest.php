<?php

use App\Models\SavedReport;
use App\Support\Tenant;

it('exports the CSV with a UTF-8 byte order and only the chosen columns', function () {
    $school = makeSchool('rbs-csv');
    $staff = staffIn($school, 'Admissions manager');
    Tenant::set($school);
    inquiryIn($school, ['phone' => '+966500000021']);

    $res = $this->actingAs($staff)->withSession(['school_id' => $school->id])
        ->get('/report-builder/csv?dataset=inquiries&columns=ref_no,status');

    $res->assertOk();
    $body = $res->streamedContent();
    expect(str_starts_with($body, "\xEF\xBB\xBF"))->toBeTrue()->and($body)->toContain('ref_no,status');
});

it('saves a valid report and refuses an invalid one', function () {
    $school = makeSchool('rbs-save');
    $staff = staffIn($school, 'Admissions manager');
    Tenant::set($school);

    $this->actingAs($staff)->withSession(['school_id' => $school->id])
        ->post('/report-builder/save', ['name' => 'Sources', 'dataset' => 'inquiries', 'columns' => 'source,status'])->assertRedirect();
    $this->actingAs($staff)->withSession(['school_id' => $school->id])
        ->post('/report-builder/save', ['name' => 'Bad', 'dataset' => 'inquiries', 'columns' => 'phone'])->assertStatus(422);

    expect(SavedReport::count())->toBe(1);
});
