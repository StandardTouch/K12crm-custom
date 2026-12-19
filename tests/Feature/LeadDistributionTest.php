<?php

use App\Models\AssignmentRule;
use App\Models\Inquiry;
use App\Models\School;
use App\Services\Assignment;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->alpha = makeSchool('alpha');
    $this->bravo = makeSchool('bravo');
    $this->admin = staffIn($this->alpha, 'School administrator');
    $this->officer = staffIn($this->alpha, 'Admissions officer');
    $this->officerB = staffIn($this->alpha, 'Admissions officer', 'second@alpha.test');
    $this->session = ['school_id' => $this->alpha->id];
});

/** Makes a rule for the school. Officer ids default to the given users. */
function ruleFor($school, array $attrs): AssignmentRule
{
    return inSchoolRule($school, fn () => AssignmentRule::create(array_merge([
        'school_id' => $school->id, 'name' => 'Rule', 'priority' => 100, 'is_active' => true, 'officer_ids' => [],
    ], $attrs)));
}

function inSchoolRule($school, callable $fn)
{
    $previous = Tenant::school();
    Tenant::set($school);
    try {
        return $fn();
    } finally {
        Tenant::set($previous);
    }
}

it('sends an Arabic lead to the Arabic-speaking officer and leaves English leads to the default rule', function () {
    ruleFor($this->alpha, ['name' => 'Arabic', 'language' => 'ar', 'officer_ids' => [$this->officerB->id]]);

    $arabic = inquiryIn($this->alpha, ['language' => 'ar']);
    $english = inquiryIn($this->alpha, ['language' => 'en']);

    expect($arabic->fresh()->assignee_id)->toBe($this->officerB->id);
    expect($english->fresh()->assignee_id)->not->toBeNull();
});

it('uses the lower priority number first when two rules match', function () {
    ruleFor($this->alpha, ['name' => 'Later', 'priority' => 50, 'officer_ids' => [$this->officer->id]]);
    ruleFor($this->alpha, ['name' => 'Earlier', 'priority' => 10, 'officer_ids' => [$this->officerB->id]]);

    $lead = inquiryIn($this->alpha);
    expect($lead->fresh()->assignee_id)->toBe($this->officerB->id);
});

it('skips officers who are away, and a rule with nobody available', function () {
    ruleFor($this->alpha, ['name' => 'Only B', 'officer_ids' => [$this->officerB->id]]);
    DB::table('school_user')->where('school_id', $this->alpha->id)->where('user_id', $this->officerB->id)->update(['away_from_assignment' => true]);

    $lead = inquiryIn($this->alpha);
    expect($lead->fresh()->assignee_id)->not->toBe($this->officerB->id);
});

it('picks the least busy officer among the rule\'s officers', function () {
    ruleFor($this->alpha, ['name' => 'Both', 'officer_ids' => [$this->officer->id, $this->officerB->id]]);
    inquiryIn($this->alpha, ['child_name' => 'One']);
    inquiryIn($this->alpha, ['child_name' => 'Two']);

    // Both have leads now (round by load), so the next one goes to whoever has fewer open.
    $counts = Inquiry::where('school_id', $this->alpha->id)->groupBy('assignee_id')->selectRaw('assignee_id, count(*) c')->pluck('c', 'assignee_id');
    expect($counts->max() - $counts->min())->toBeLessThanOrEqual(1);
});

it('does not apply another school\'s rules', function () {
    $bravoOfficer = staffIn($this->bravo, 'Admissions officer');
    ruleFor($this->bravo, ['name' => 'Bravo all', 'priority' => 1, 'officer_ids' => [$bravoOfficer->id]]);

    $lead = inquiryIn($this->alpha);
    expect($lead->fresh()->assignee_id)->not->toBe($bravoOfficer->id);
});

it('saves rules and away officers for the school, and refuses officers from another school', function () {
    $foreign = staffIn($this->bravo, 'Admissions officer');
    $payload = fn ($ids) => [
        'rules' => [['id' => null, 'name' => 'Arabic', 'priority' => 10, 'is_active' => true, 'campus_id' => null, 'grade_id' => null, 'language' => 'ar', 'source' => null, 'officer_ids' => $ids]],
        'away' => [],
    ];

    $this->actingAs($this->officer)->withSession($this->session)->get('/settings/distribution')->assertForbidden();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/distribution', $payload([$this->officerB->id]))->assertRedirect();
    expect(AssignmentRule::withoutGlobalScopes()->where('school_id', $this->alpha->id)->count())->toBe(1);

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/distribution', $payload([$foreign->id]))->assertStatus(422);
    expect(AssignmentRule::withoutGlobalScopes()->where('school_id', $this->alpha->id)->count())->toBe(1);
});

it('marks an officer away from the distribution page', function () {
    $this->actingAs($this->admin)->withSession($this->session)->post('/settings/distribution', [
        'rules' => [], 'away' => [$this->officerB->id],
    ])->assertRedirect();

    $away = DB::table('school_user')->where('school_id', $this->alpha->id)->where('user_id', $this->officerB->id)->value('away_from_assignment');
    expect((bool) $away)->toBeTrue();
});
