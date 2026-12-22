<?php

use App\Http\Controllers\ReportController;
use App\Support\XlsxWriter;

it('exports every fixed report as xlsx, and still exports csv', function () {
    $school = makeSchool('xlsx');
    $admin = staffIn($school, 'School administrator');

    foreach (array_keys(ReportController::REPORTS) as $key) {
        $res = $this->actingAs($admin)->withSession(['school_id' => $school->id])->get("/reports/{$key}/export?format=xlsx");
        $res->assertOk()->assertHeader('content-type', XlsxWriter::MIME);
        expect(substr($res->streamedContent(), 0, 2))->toBe('PK');
    }
    $this->actingAs($admin)->withSession(['school_id' => $school->id])->get('/reports/funnel/export')->assertOk();
});
