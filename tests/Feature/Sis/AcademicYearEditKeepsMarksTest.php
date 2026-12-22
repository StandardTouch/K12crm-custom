<?php

require_once __DIR__.'/../../Support/SisGradebookHelpers.php';

use App\Models\Sis\AcademicYear;
use App\Models\Sis\Assessment;
use App\Models\Sis\AuditLog;
use App\Models\Sis\GradingPeriod;
use App\Models\Sis\Term;

/** The year as the edit form posts it. */
function yearForm(array $f): array
{
    return inSchool($f['school'], function () use ($f) {
        $year = AcademicYear::with('terms.gradingPeriods')->findOrFail($f['year']->id);

        return [
            'name' => $year->name, 'campus_id' => null, 'status' => $year->status,
            'starts_on' => $year->starts_on->toDateString(), 'ends_on' => $year->ends_on->toDateString(),
            'terms' => $year->terms->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name, 'starts_on' => $t->starts_on->toDateString(), 'ends_on' => $t->ends_on->toDateString(),
                'grading_periods' => $t->gradingPeriods->map(fn ($p) => [
                    'id' => $p->id, 'name' => $p->name, 'starts_on' => $p->starts_on->toDateString(), 'ends_on' => $p->ends_on->toDateString(),
                ])->all(),
            ])->all(),
        ];
    });
}

function yearAdmin(array $f)
{
    static $admins = [];
    $admin = $admins[$f['school']->slug] ??= staffIn($f['school'], 'School administrator', 'year-admin@'.$f['school']->slug.'.test');

    return test()->actingAs($admin)->withSession(['school_id' => $f['school']->id]);
}

it('refuses to remove a grading period or a term that has marks, and saves nothing else', function () {
    $f = gbFixture();
    gbAssessments($f);

    $form = yearForm($f);
    $form['terms'][0]['grading_periods'] = [];
    yearAdmin($f)->put("/sis/setup/years/{$f['year']->id}", $form)->assertSessionHasErrors('terms.0.grading_periods');

    $form = yearForm($f);
    $form['name'] = 'Renamed';
    $form['terms'] = [];
    yearAdmin($f)->put("/sis/setup/years/{$f['year']->id}", $form)->assertSessionHasErrors('terms');

    inSchool($f['school'], function () use ($f) {
        expect(Assessment::count())->toBe(2)
            ->and(GradingPeriod::find($f['period']->id))->not->toBeNull()
            ->and(AcademicYear::find($f['year']->id)->name)->toBe('2026-2027');
    });
});

it('marks in-use rows in the edit form, updates them in place and audits an unused removal', function () {
    $f = gbFixture();
    gbAssessments($f);

    yearAdmin($f)->get("/sis/setup/years/{$f['year']->id}/edit")->assertOk()->assertInertia(fn ($page) => $page
        ->where('year.terms.0.in_use', true)->where('year.terms.0.grading_periods.0.in_use', true));

    $form = yearForm($f);
    $form['terms'][0]['ends_on'] = '2026-12-18';
    $form['terms'][0]['grading_periods'][] = ['name' => 'Spare', 'starts_on' => '2026-09-01', 'ends_on' => '2026-10-01'];
    yearAdmin($f)->put("/sis/setup/years/{$f['year']->id}", $form)->assertSessionHasNoErrors();
    inSchool($f['school'], function () use ($f) {
        expect(GradingPeriod::find($f['period']->id)->term->ends_on->toDateString())->toBe('2026-12-18')
            ->and(Assessment::count())->toBe(2);
    });

    $form = yearForm($f);
    $form['terms'][0]['grading_periods'] = array_values(array_filter($form['terms'][0]['grading_periods'], fn ($p) => $p['name'] !== 'Spare'));
    yearAdmin($f)->put("/sis/setup/years/{$f['year']->id}", $form)->assertSessionHasNoErrors();
    inSchool($f['school'], function () {
        expect(GradingPeriod::where('name', 'Spare')->exists())->toBeFalse()
            ->and(AuditLog::where('action', 'setup.period.remove')->exists())->toBeTrue();
    });
});
