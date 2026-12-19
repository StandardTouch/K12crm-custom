<?php

use App\Models\DiscountRule;
use App\Support\Tenant;

it('saves a sibling discount rule from the screen, stored as basis points', function () {
    $school = makeSchool('fee-screen');
    $staff = staffIn($school, 'Finance officer');
    Tenant::set($school);

    $this->actingAs($staff)->withSession(['school_id' => $school->id])
        ->post('/finance/rules', ['label' => 'Second child', 'kind' => 'sibling', 'child_position' => 2, 'percent' => 12.5])
        ->assertRedirect();

    $rule = DiscountRule::first();
    expect($rule->percent_bp)->toBe(1250)->and($rule->child_position)->toBe(2);
});
