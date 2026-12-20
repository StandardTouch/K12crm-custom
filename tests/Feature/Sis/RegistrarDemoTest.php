<?php

require_once __DIR__.'/../../Support/SisLaneEHelpers.php';

use App\Models\Sis\AcademicYear;
use App\Models\Sis\AuthoritySubmission;
use App\Models\Sis\ImportBatch;
use App\Models\Sis\RolloverRun;
use App\Services\Sis\SisDemo;

it('loads the registrar demo once: a rejected submission and a sample import, with no extra academic year', function () {
    $e = eSchool('regdemo');
    [$family] = s1Family($e['school'], 'Demo Fam', '0507000001');
    $child = s1Child($e['school'], $family, 'Nada', 'Demo');
    eEnrol($e['school'], $e['from'], $child, $e['campus']->id, $e['grade3']->id);

    $years = inSchool($e['school'], fn () => AcademicYear::count());
    SisDemo::load($e['school']);
    SisDemo::load($e['school']);

    inSchool($e['school'], function () use ($e, $years) {
        expect(AcademicYear::count())->toBe($years)
            ->and(RolloverRun::where('status', 'preview')->count())->toBe(1)
            ->and(AuthoritySubmission::where('status', 'rejected')->count())->toBe(1)
            ->and(ImportBatch::count())->toBe(1);
    });
});
