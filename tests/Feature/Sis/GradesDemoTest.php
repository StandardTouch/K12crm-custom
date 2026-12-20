<?php

require_once __DIR__.'/../../Support/SisGradebookHelpers.php';

use App\Models\Sis\Assessment;
use App\Models\Sis\IssuedDocument;
use App\Models\Sis\ReportCard;
use App\Models\Sis\TermResult;
use App\Services\Sis\Demo\GradesDemo;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('local'));

it('creates demo assessments and computed marks for the first class groups, once', function () {
    $f = gbFixture();
    inSchool($f['school'], function () use ($f) {
        (new GradesDemo)->load($f['school']);
        $count = Assessment::where('is_demo', true)->count();
        expect($count)->toBe(2)
            ->and(TermResult::where('class_group_id', $f['group']->id)->count())->toBe(3);

        (new GradesDemo)->load($f['school']);
        expect(Assessment::where('is_demo', true)->count())->toBe(2);
    });
});

it('publishes one section of demo report cards with a transcript, once', function () {
    $f = gbReportFixture();
    inSchool($f['school'], function () use ($f) {
        (new GradesDemo)->load($f['school']);
        $cards = ReportCard::where('is_demo', true)->get();
        expect($cards)->toHaveCount(3)
            ->and($cards->pluck('status')->unique()->all())->toBe(['published'])
            ->and(IssuedDocument::where('type', 'transcript')->where('is_demo', true)->count())->toBe(1);

        (new GradesDemo)->load($f['school']);
        expect(ReportCard::count())->toBe(3)
            ->and(IssuedDocument::where('is_demo', true)->count())->toBe(1);
    });
});
