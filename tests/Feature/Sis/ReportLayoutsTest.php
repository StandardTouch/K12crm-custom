<?php

require_once __DIR__.'/../../Support/SisGradebookHelpers.php';

use App\Models\Sis\ReportCard;
use App\Services\Pdf;
use App\Services\Sis\Gpa;
use App\Services\Sis\ReportCards;
use App\Services\Sis\ReportLayouts;
use App\Services\Sis\ReportTemplates;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('local'));

function rlRow(string $subject, ?float $percent, ?string $band, ?float $points, ?float $credits = null): array
{
    return ['subject' => $subject, 'subjectAr' => null, 'percent' => $percent, 'band' => $band, 'points' => $points, 'credits' => $credits];
}

it('averages grade points by credits and marks the honor roll at 3.5', function () {
    // (4 x 3 + 3 x 1) / 4 = 3.75
    expect(Gpa::weighted([['points' => 4.0, 'credits' => 3], ['points' => 3.0, 'credits' => 1]]))->toBe(3.75)
        ->and(Gpa::weighted([['points' => 2.0, 'credits' => null], ['points' => null, 'credits' => 1]]))->toBeNull()
        ->and(Gpa::honorRoll(3.75))->toBeTrue()
        ->and(Gpa::honorRoll(3.4))->toBeFalse()
        ->and(Gpa::honorRoll(null))->toBeFalse();
});

it('builds the american layout with term and cumulative GPA from earlier published periods', function () {
    $results = [rlRow('Maths', 92, 'A', 4.0, 1.0), rlRow('Art', 74, 'C', 2.0, 0.5)];
    $history = [rlRow('Maths', 80, 'B', 3.0, 1.0)];
    $layout = ReportLayouts::build('american', $results, $history, [], null, null);

    expect($layout['key'])->toBe('american')
        ->and(collect($layout['columns'])->pluck('key')->all())->toBe(['subject', 'grade', 'credits', 'points'])
        ->and($layout['summary'][0]['value'])->toBe('3.33')          // term: (4 x 1 + 2 x 0.5) / 1.5
        ->and($layout['summary'][1]['value'])->toBe('3.20')          // cumulative: (3 x 1 + 4 x 1 + 2 x 0.5) / 2.5
        ->and($layout['summary'][2]['value'])->toBe('No');
});

it('gives the ib layout its scores and the ATL and core fields', function () {
    $results = [rlRow('Language A', null, '6', 6.0), rlRow('Biology', null, '5', 5.0)];
    $layout = ReportLayouts::build('ib', $results, [], ['atl' => 'Strong research skills', 'tok' => 'Good essay', 'cas' => ''], null, null);

    expect(collect($layout['columns'])->pluck('key')->all())->toBe(['subject', 'score'])
        ->and($layout['rows'][0]['score'])->toBe(6.0)
        ->and($layout['summary'][0]['value'])->toBe('Strong research skills')
        ->and($layout['summary'][1]['value'])->toBe('Good essay')
        ->and($layout['summary'][3]['value'])->toBeNull();
});

it('reads the cbse co-scholastic lines and averages the scholastic marks', function () {
    $results = [rlRow('Maths', 80, 'A1', null), rlRow('English', 70, 'B1', null)];
    $layout = ReportLayouts::build('cbse', $results, [], ['coscholastic' => "Art: A\nSports: B\nno colon here\n"], null, null);

    expect($layout['rows'])->toHaveCount(4)
        ->and($layout['rows'][2])->toMatchArray(['subject' => 'Art', 'grade' => 'A'])
        ->and($layout['summary'][0]['value'])->toBe(75.0);
});

it('reads early years areas and falls back to the rubric bands when none are written', function () {
    $with = ReportLayouts::build('early_years', [rlRow('Literacy', 60, 'Expected', 2)], [], ['areas' => "Communication: Exceeding\nMotor skills: Emerging"], null, null);
    expect($with['rows'])->toBe([
        ['subject' => 'Communication', 'level' => 'Exceeding'],
        ['subject' => 'Motor skills', 'level' => 'Emerging'],
    ]);

    $without = ReportLayouts::build('early_years', [rlRow('Literacy', 60, 'Expected', 2)], [], [], null, null);
    expect($without['rows'])->toBe([['subject' => 'Literacy', 'level' => 'Expected']]);
});

it('gives the moe layout subject totals and an overall average', function () {
    $layout = ReportLayouts::build('moe', [rlRow('Arabic', 90, 'A', null), rlRow('Maths', 70, 'C', null)], [], [], ['present' => 9, 'total' => 10, 'percent' => 90.0], null);
    expect($layout['rows'][0])->toMatchArray(['mark' => 90.0, 'total' => 90.0])
        ->and($layout['summary'][0]['value'])->toBe(80.0)
        ->and($layout['summary'][1]['value'])->toBe('9 / 10 (90%)');
});

it('keeps only known extra fields and drops blanks', function () {
    expect(ReportCards::cleanExtra(['atl' => ' Good ', 'tok' => '', 'bogus' => 'x']))->toBe(['atl' => 'Good'])
        ->and(ReportCards::cleanExtra(['tok' => '  ']))->toBeNull();
});

it('draws a report card in the american layout and an early years one as PDF', function () {
    $f = gbReportFixture();
    inSchool($f['school'], function () use ($f) {
        $template = ReportTemplates::createDefault('american', null);
        $cards = [];
        foreach ($f['students'] as $student) {
            ReportCards::generate($f['period'], $f['section'], $f['registrar']);
        }
        ReportCard::query()->update(['template_id' => $template->id]);
        $card = ReportCard::where('student_id', $f['students'][0]->id)->firstOrFail();
        $card->forceFill(['data' => ReportCards::snapshot($card->fresh())])->save();
        $fresh = $card->fresh();

        expect($fresh->data['layout']['key'])->toBe('american')
            ->and(substr(ReportCards::pdf($fresh), 0, 4))->toBe('%PDF');

        $template2 = ReportTemplates::createDefault('early_years', null);
        $fresh->forceFill(['template_id' => $template2->id])->save();
        expect(substr(ReportCards::pdf($fresh->fresh()), 0, 4))->toBe('%PDF');
    });
});

it('creates one general template per layout and then leaves them as they are', function () {
    inSchool(s1School('layouts-'.random_int(1, 999999), true), function () {
        ReportTemplates::ensureDefaults();
        ReportTemplates::ensureDefaults();
        expect(\App\Models\Sis\ReportTemplate::count())->toBe(count(ReportTemplates::LAYOUTS));
        expect(Pdf::shape('المدرسة'))->not->toBe('المدرسة');
    });
});
