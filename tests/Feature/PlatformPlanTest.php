<?php

use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\PlanUsage;

it('assigns a plan to a school, audits it, and shows the caps with usage', function () {
    $school = makeSchool('plan-a');
    $admin = User::create(['name' => 'Operator', 'email' => 'op-plan@standardtouch.test', 'password' => bcrypt('x'), 'is_super_admin' => true]);
    $growth = Plan::where('name', 'Growth')->firstOrFail();

    $this->actingAs($admin)->post("/platform/schools/{$school->id}/plan", ['plan_id' => $growth->id])->assertRedirect();

    expect($school->fresh()->plan_id)->toBe($growth->id)
        ->and(PlatformAuditLog::where('action', 'plan.set')->where('school_id', $school->id)->exists())->toBeTrue();

    $usage = PlanUsage::forSchool($school->fresh());
    expect($usage['plan'])->toBe('Growth')
        ->and($usage['messages']['cap'])->toBe($growth->monthly_message_cap)
        ->and($usage['messages']['used'])->toBe(0);
});

it('shows no caps for a school without a plan', function () {
    $school = makeSchool('plan-none');

    $usage = PlanUsage::forSchool($school);

    expect($usage['plan'])->toBeNull()
        ->and($usage['seats']['cap'])->toBeNull();
});
