<?php

require_once __DIR__.'/../../Support/SisGradebookHelpers.php';

use App\Models\Sis\Assessment;
use App\Models\Sis\AssessmentScore;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\PeriodLock;
use App\Models\Sis\ScoreChange;
use App\Models\Sis\ScoreCorrection;
use App\Models\Sis\TermResult;
use App\Models\Sis\GradingScheme;
use App\Services\Sis\Gradebook;
use App\Services\Sis\Grading;
use Inertia\Testing\AssertableInertia;

function gbSave(array $f, Assessment $a, array $rows, $user = null): void
{
    Gradebook::saveScores($a, $rows, $user ?? $f['teacher']);
}

it('shows the grid to the teacher of the class group with the score columns', function () {
    $f = gbFixture();
    ['quiz' => $quiz] = gbAssessments($f);

    $this->actingAs($f['teacher'])->withSession(['school_id' => $f['school']->id])
        ->get('/sis/gradebook?class_group='.$f['group']->id.'&period='.$f['period']->id)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Sis/Gradebook/Index', false)
            ->where('grid.assessments.0.name', 'Quiz')
            ->has('grid.students', 3));
});

it('stops a teacher with no assignment from opening or scoring the class group', function () {
    $f = gbFixture();
    ['quiz' => $quiz] = gbAssessments($f);

    $this->actingAs($f['other'])->withSession(['school_id' => $f['school']->id])
        ->get('/sis/gradebook?class_group='.$f['group']->id)
        ->assertInertia(fn (AssertableInertia $page) => $page->where('selected', null));

    $this->actingAs($f['other'])->withSession(['school_id' => $f['school']->id])
        ->patch('/sis/gradebook/assessments/'.$quiz->id.'/scores', ['changes' => [['student_id' => $f['students'][0]->id, 'status' => 'scored', 'score' => 10]]])
        ->assertForbidden();
});

it('leaves missing, exempt and absent out of the average and keeps zero distinct from missing', function () {
    $f = gbFixture();
    ['quiz' => $quiz, 'exam' => $exam] = gbAssessments($f);
    [$amal, $bilal, $carla] = $f['students'];

    inSchool($f['school'], function () use ($f, $quiz, $exam, $amal, $bilal, $carla) {
        gbSave($f, $quiz, [
            ['student_id' => $amal->id, 'status' => 'scored', 'score' => 18],   // 90%
            ['student_id' => $bilal->id, 'status' => 'scored', 'score' => 0],   // a true zero: 0%
            ['student_id' => $carla->id, 'status' => 'missing'],
        ]);
        gbSave($f, $exam, [
            ['student_id' => $amal->id, 'status' => 'scored', 'score' => 70],   // 70%
            ['student_id' => $bilal->id, 'status' => 'absent'],
            ['student_id' => $carla->id, 'status' => 'exempt'],
        ]);

        // Amal: (40 x 90 + 60 x 70) / 100 = 78. Bilal: quiz 0 counts, exam absent is left out: 0.
        // Carla: both left out, so no mark at all.
        $results = TermResult::where('class_group_id', $f['group']->id)->get()->keyBy('student_id');
        expect($results[$amal->id]->percent)->toBe(78.0)
            ->and($results[$amal->id]->band)->toBe('Very good')
            ->and($results[$bilal->id]->percent)->toBe(0.0)
            ->and($results[$carla->id]->percent)->toBeNull();

        expect(AssessmentScore::where('assessment_id', $quiz->id)->where('student_id', $carla->id)->first()->status)->toBe('missing');
        expect(AssessmentScore::where('assessment_id', $quiz->id)->where('student_id', $bilal->id)->first()->score)->toBe(0.0);
    });
});

it('counts absent as zero when the school sets the rule', function () {
    $f = gbFixture();
    ['quiz' => $quiz, 'exam' => $exam] = gbAssessments($f);
    [$amal] = $f['students'];
    inSchool($f['school'], function () use ($f, $quiz, $exam, $amal) {
        $f['school']->forceFill(['settings' => ['sis' => ['absent_rule' => 'zero']]])->save();
        $f['school']->refresh();
        gbSave($f, $quiz, [['student_id' => $amal->id, 'status' => 'scored', 'score' => 20]]);
        gbSave($f, $exam, [['student_id' => $amal->id, 'status' => 'absent']]);
        // quiz 100% x 40, exam 0 x 60 => 40
        expect(TermResult::where('student_id', $amal->id)->first()->percent)->toBe(40.0);
    });
});

it('refuses a score over the maximum unless the assessment allows it, and keeps history', function () {
    $f = gbFixture();
    ['quiz' => $quiz] = gbAssessments($f);
    [$amal] = $f['students'];
    inSchool($f['school'], function () use ($f, $quiz, $amal) {
        expect(fn () => gbSave($f, $quiz, [['student_id' => $amal->id, 'status' => 'scored', 'score' => 25]]))
            ->toThrow(\Illuminate\Validation\ValidationException::class);

        gbSave($f, $quiz, [['student_id' => $amal->id, 'status' => 'scored', 'score' => 12]]);
        gbSave($f, $quiz, [['student_id' => $amal->id, 'status' => 'scored', 'score' => 15, 'version' => 1]]);
        expect(ScoreChange::count())->toBe(2)
            ->and((float) ScoreChange::orderBy('id')->first()->after['score'])->toBe(12.0);

        expect(fn () => gbSave($f, $quiz, [['student_id' => $amal->id, 'status' => 'scored', 'score' => 16, 'version' => 1]]))
            ->toThrow(\Illuminate\Validation\ValidationException::class);
    });
});

it('computes a rubric score from the levels and the max', function () {
    $f = gbFixture();
    ['quiz' => $quiz] = gbAssessments($f);
    [$amal] = $f['students'];
    inSchool($f['school'], function () use ($f, $quiz, $amal) {
        gbSave($f, $quiz, [['student_id' => $amal->id, 'status' => 'scored', 'rubric' => ['reading' => 4, 'writing' => 2]]]);
        // average level 3 of 4, on max 20 => 15
        expect(AssessmentScore::where('student_id', $amal->id)->first()->score)->toBe(15.0);
    });
});

it('locks the period, refuses direct edits, and applies an approved correction with history', function () {
    $f = gbFixture();
    ['quiz' => $quiz] = gbAssessments($f);
    [$amal] = $f['students'];
    inSchool($f['school'], function () use ($f, $quiz, $amal) {
        gbSave($f, $quiz, [['student_id' => $amal->id, 'status' => 'scored', 'score' => 10]]);
        Gradebook::lock($f['group'], $f['period'], $f['head'], 'End of term');
        expect(Gradebook::isLocked($f['group'], $f['period']))->toBeTrue();
        expect(fn () => gbSave($f, $quiz, [['student_id' => $amal->id, 'status' => 'scored', 'score' => 12]]))
            ->toThrow(\Illuminate\Validation\ValidationException::class);
        expect(GradingScheme::first()->isLocked())->toBeTrue();
    });

    $score = inSchool($f['school'], fn () => AssessmentScore::where('student_id', $amal->id)->first());
    $this->actingAs($f['teacher'])->withSession(['school_id' => $f['school']->id])
        ->post('/sis/gradebook/scores/'.$score->id.'/corrections', ['new_score' => 14, 'new_status' => 'scored', 'reason' => 'Wrong total on the sheet'])
        ->assertRedirect();

    $correction = inSchool($f['school'], fn () => ScoreCorrection::firstOrFail());
    expect($correction->status)->toBe('pending');

    $this->actingAs($f['teacher'])->withSession(['school_id' => $f['school']->id])
        ->post('/sis/gradebook/corrections/'.$correction->id.'/decide', ['decision' => 'approve'])
        ->assertForbidden();

    $this->actingAs($f['head'])->withSession(['school_id' => $f['school']->id])
        ->post('/sis/gradebook/corrections/'.$correction->id.'/decide', ['decision' => 'approve', 'note' => 'Checked'])
        ->assertRedirect();

    inSchool($f['school'], function () use ($correction, $amal, $quiz) {
        expect(AssessmentScore::where('student_id', $amal->id)->where('assessment_id', $quiz->id)->first()->score)->toBe(14.0)
            ->and($correction->fresh()->status)->toBe('approved')
            ->and(ScoreChange::where('reason', 'like', 'Correction #%')->count())->toBe(1)
            ->and(ScoreChange::count())->toBe(2);
        expect(TermResult::where('student_id', $amal->id)->first()->percent)->toBe(70.0);
    });
});

it('refuses a correction without a reason and one for an unlocked period', function () {
    $f = gbFixture();
    ['quiz' => $quiz] = gbAssessments($f);
    [$amal] = $f['students'];
    inSchool($f['school'], function () use ($f, $quiz, $amal) {
        gbSave($f, $quiz, [['student_id' => $amal->id, 'status' => 'scored', 'score' => 10]]);
        $score = AssessmentScore::where('student_id', $amal->id)->first();
        expect(fn () => Gradebook::requestCorrection($score, ['score' => 12, 'status' => 'scored'], 'typo', $f['teacher']))
            ->toThrow(\Illuminate\Validation\ValidationException::class);

        Gradebook::lock($f['group'], $f['period'], $f['head']);
        expect(fn () => Gradebook::requestCorrection($score, ['score' => 12, 'status' => 'scored'], '  ', $f['teacher']))
            ->toThrow(\Illuminate\Validation\ValidationException::class);
    });
});

it('imports a CSV, skips unknown students and reports each row', function () {
    $f = gbFixture();
    ['quiz' => $quiz] = gbAssessments($f);
    [$amal, $bilal] = $f['students'];
    inSchool($f['school'], function () use ($f, $quiz, $amal, $bilal) {
        $amal->forceFill(['student_no' => 'GB-A1'])->save();
        $bilal->forceFill(['student_no' => 'GB-B1'])->save();

        $csv = "student_no,score,status,comment\nGB-A1,17,scored,Well done\nGB-B1,,missing,\nGB-ZZ,5,scored,\nGB-A1,99,scored,\n";
        $result = Gradebook::importCsv($quiz, $csv, $f['teacher']);

        expect($result['updated'])->toBe(2)
            ->and($result['skipped'])->toBe(2)
            ->and($result['errors'][0]['line'])->toBe(4)
            ->and(AssessmentScore::where('student_id', $amal->id)->first()->score)->toBe(17.0)
            ->and(AssessmentScore::where('student_id', $bilal->id)->first()->status)->toBe('missing');
    });
});

it('refuses a CSV without the score column', function () {
    $f = gbFixture();
    ['quiz' => $quiz] = gbAssessments($f);
    inSchool($f['school'], function () use ($f, $quiz) {
        expect(fn () => Gradebook::importCsv($quiz, "name,mark\nx,1\n", $f['teacher']))
            ->toThrow(\Illuminate\Validation\ValidationException::class);
    });
});

it('keeps Grading banding for the term mark and locks the scheme version', function () {
    $f = gbFixture();
    ['quiz' => $quiz] = gbAssessments($f);
    [$amal] = $f['students'];
    inSchool($f['school'], function () use ($f, $quiz, $amal) {
        gbSave($f, $quiz, [['student_id' => $amal->id, 'status' => 'scored', 'score' => 4]]);
        $scheme = Grading::schemeFor($f['campus'], null, $f['year']->id);
        expect(TermResult::where('student_id', $amal->id)->first()->rule_version)->toContain('scheme '.$scheme->id.' v1')
            ->and($scheme->fresh()->isLocked())->toBeTrue();
        expect(PeriodLock::count())->toBe(0);
    });
});
