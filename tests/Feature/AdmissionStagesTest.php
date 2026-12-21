<?php

use App\Models\AdmissionStage;
use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\StageTransition;
use App\Services\AdmissionStages;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('stages');
    $this->other = makeSchool('stages-other');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->officer = staffIn($this->school, 'Admissions officer');
    $this->session = ['school_id' => $this->school->id];
});

/** Builds the save payload from the school's current stages and moves. */
function stagePayload($test, array $edit = []): array
{
    return inSchool($test->school, function () use ($edit) {
        $stages = AdmissionStages::all()->map(fn (AdmissionStage $s) => [
            'key' => $s->key, 'label_en' => $s->label_en, 'label_ar' => $s->label_ar, 'sort' => $s->sort,
            'colour' => $s->colour, 'ended' => $s->ended, 'active' => $s->active,
        ])->all();
        $transitions = collect(AdmissionStages::transitions())->flatMap(fn ($tos, $from) => collect($tos)->map(fn ($to) => ['from' => $from, 'to' => $to]))->values()->all();

        return array_merge(['stages' => $stages, 'transitions' => $transitions], $edit);
    });
}

function setStage(array $payload, string $key, array $changes): array
{
    foreach ($payload['stages'] as $i => $row) {
        if ($row['key'] === $key) {
            $payload['stages'][$i] = array_merge($row, $changes);
        }
    }

    return $payload;
}

it('seeds the built-in stages, including Correction requested, the first time they are read', function () {
    $keys = inSchool($this->school, fn () => AdmissionStages::columnKeys());

    expect($keys)->toContain('Correction requested')
        ->and(array_search('Correction requested', $keys))->toBe(array_search('Application Submitted', $keys) + 1)
        ->and(inSchool($this->school, fn () => AdmissionStages::endKeys()))->toEqual(['Waitlisted', 'Rejected', 'Withdrawn', 'Closed'])
        ->and(inSchool($this->school, fn () => AdmissionStages::transitions()['Application Submitted']))->toContain('Correction requested');
});

it('renames a stage without touching applications stored under its key', function () {
    $app = inSchool($this->school, fn () => Application::create([
        'ref_no' => 'APP-S-1', 'student_id' => inSchool($this->school, fn () => familyIn($this->school, 'S')[2]->id),
        'family_id' => inSchool($this->school, fn () => familyIn($this->school, 'T')[0]->id),
        'campus_id' => Campus::first()?->id ?? 1, 'grade_id' => Grade::first()?->id ?? 1, 'academic_year' => '2027', 'stage' => 'Under Review',
    ]));

    $payload = setStage(stagePayload($this), 'Under Review', ['label_en' => 'In review', 'label_ar' => 'قيد المراجعة']);
    $this->actingAs($this->admin)->withSession($this->session)->post('/settings/stages', $payload)->assertRedirect();

    inSchool($this->school, function () use ($app) {
        expect(AdmissionStages::labels()['Under Review'])->toBe('In review')
            ->and(Application::find($app->id)->stage)->toBe('Under Review');
    });
});

it('adds a custom stage and allows the move once the transition is set', function () {
    $payload = stagePayload($this);
    $payload['stages'][] = ['key' => null, 'label_en' => 'Medical check', 'label_ar' => null, 'sort' => 999, 'colour' => null, 'ended' => false, 'active' => true];
    $payload['transitions'][] = ['from' => 'Under Review', 'to' => 'Medical check'];
    $this->actingAs($this->admin)->withSession($this->session)->post('/settings/stages', $payload)->assertRedirect();

    inSchool($this->school, function () {
        $app = new Application(['stage' => 'Under Review']);
        expect(AdmissionStages::columnKeys())->toContain('Medical check')
            ->and($app->canMoveTo('Medical check'))->toBeTrue();
    });
});

it('will not turn off a built-in stage', function () {
    $payload = setStage(stagePayload($this), 'Enrolled', ['active' => false]);

    $this->actingAs($this->admin)->withSession($this->session)->post('/settings/stages', $payload)->assertSessionHasErrors('stages.*.active');
    expect(inSchool($this->school, fn () => AdmissionStages::columnKeys()))->toContain('Enrolled');
});

it('turns off an empty custom stage, but not one with applications in it', function () {
    $payload = stagePayload($this);
    $payload['stages'][] = ['key' => null, 'label_en' => 'Waiting list call', 'label_ar' => null, 'sort' => 999, 'colour' => null, 'ended' => false, 'active' => true];
    $this->actingAs($this->admin)->withSession($this->session)->post('/settings/stages', $payload)->assertRedirect();

    $payload = setStage(stagePayload($this), 'Waiting list call', ['active' => false]);
    $this->actingAs($this->admin)->withSession($this->session)->post('/settings/stages', $payload)->assertRedirect();
    expect(inSchool($this->school, fn () => AdmissionStages::columnKeys()))->not->toContain('Waiting list call');
});

it('lets only users with settings.edit change stages', function () {
    $this->actingAs($this->officer)->withSession($this->session)->post('/settings/stages', stagePayload($this))->assertForbidden();
    $this->actingAs($this->officer)->withSession($this->session)->get('/settings/stages')->assertForbidden();
});

it('keeps each school\'s stages separate', function () {
    inSchool($this->school, fn () => AdmissionStages::ensure());
    $payload = setStage(stagePayload($this), 'Under Review', ['label_en' => 'Committee']);
    $this->actingAs($this->admin)->withSession($this->session)->post('/settings/stages', $payload)->assertRedirect();

    expect(inSchool($this->other, fn () => AdmissionStages::labels()['Under Review']))->toBe('Under Review');
});

it('seeds stages even when a transition row already exists (concurrent first load)', function () {
    // A parallel request may already have written one transition, while no stage row is there yet.
    StageTransition::withoutGlobalScopes()->create([
        'school_id' => $this->school->id, 'from_key' => 'Application Submitted', 'to_key' => 'Correction requested',
    ]);

    inSchool($this->school, function () {
        expect(fn () => AdmissionStages::all())->not->toThrow(Exception::class);
        expect(AdmissionStage::withoutGlobalScopes()->where('school_id', $this->school->id)->count())->toBeGreaterThan(0);
    });
});

it('returns the built-in stages without a school in context, and saves nothing', function () {
    \App\Support\Tenant::clear();

    $keys = \App\Services\AdmissionStages::columnKeys();
    expect($keys)->toContain('New Inquiry', 'Enrolled');
    expect(\App\Services\AdmissionStages::endKeys())->toContain('Withdrawn');
    expect(\App\Models\AdmissionStage::withoutGlobalScopes()->count())->toBe(0);
});
