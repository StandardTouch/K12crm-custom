<?php

use App\Models\Inquiry;
use App\Models\LeadForecast;
use App\Services\AiSales\ForecastAccuracy;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('forecast-acc');
    $this->admin = staffIn($this->school, 'School administrator', 'admin@forecast-acc.test');
    $this->finance = staffIn($this->school, 'Finance officer', 'fin@forecast-acc.test');
    Tenant::set($this->school);
    $this->won = Inquiry::create(['parent_name' => 'W', 'child_name' => 'W', 'ref_no' => 'INQ-W', 'source' => 'Website', 'status' => 'Enrolled']);
    $this->open = Inquiry::create(['parent_name' => 'O', 'child_name' => 'O', 'ref_no' => 'INQ-O', 'source' => 'Website', 'status' => 'New']);
    Tenant::clear();
});

it('takes one snapshot per open lead per day, and skips leads already closed', function () {
    Tenant::set($this->school);
    expect(ForecastAccuracy::snapshotOpenLeads())->toBe(1)
        ->and(ForecastAccuracy::snapshotOpenLeads())->toBe(0)
        ->and(LeadForecast::where('inquiry_id', $this->open->id)->count())->toBe(1);
    Tenant::clear();
});

it('settles a snapshot once its horizon has passed, as enrolled or not', function () {
    Tenant::set($this->school);
    $old = now()->subDays(90);
    $wonSnap = LeadForecast::create(['school_id' => $this->school->id, 'inquiry_id' => $this->won->id, 'tier' => 'Hot', 'probability' => 80, 'horizon_days' => 60, 'computed_at' => $old]);
    $openSnap = LeadForecast::create(['school_id' => $this->school->id, 'inquiry_id' => $this->open->id, 'tier' => 'Cold', 'probability' => 10, 'horizon_days' => 60, 'computed_at' => $old]);
    $recent = LeadForecast::create(['school_id' => $this->school->id, 'inquiry_id' => $this->open->id, 'tier' => 'Warm', 'probability' => 40, 'horizon_days' => 60, 'computed_at' => now()->subDays(3)]);
    Tenant::clear();

    Tenant::set($this->school);
    // The won lead was last updated when it was created, which is well inside its horizon.
    Inquiry::where('id', $this->won->id)->update(['updated_at' => $old->copy()->addDays(10)]);
    expect(ForecastAccuracy::settle())->toBe(2)
        ->and($wonSnap->fresh()->outcome)->toBe('enrolled')
        ->and($openSnap->fresh()->outcome)->toBe('not_enrolled')
        ->and($recent->fresh()->outcome)->toBeNull();
    Tenant::clear();
});

it('reports the actual rate and forecast average per tier, and hides probabilities until the sample is large', function () {
    Tenant::set($this->school);
    foreach ([[true, 80], [false, 60], [false, 20]] as [$won, $p]) {
        LeadForecast::create(['school_id' => $this->school->id, 'inquiry_id' => $this->open->id, 'tier' => 'Hot', 'probability' => $p, 'horizon_days' => 60, 'computed_at' => now()->subDays(90), 'outcome' => $won ? 'enrolled' : 'not_enrolled']);
    }
    $report = ForecastAccuracy::report();
    expect($report['enough'])->toBeFalse()
        ->and($report['rows'][0])->toMatchArray(['tier' => 'Hot', 'snapshots' => 3, 'enrolled' => 1, 'actual_rate' => 33.3, 'forecast_rate' => 53.3]);
    Tenant::clear();
});

it('shows the accuracy page to forecast viewers only', function () {
    $this->actingAs($this->admin)->withSession(['school_id' => $this->school->id])->get('/ai/forecast-accuracy')->assertOk();
    $this->actingAs($this->finance)->withSession(['school_id' => $this->school->id])->get('/ai/forecast-accuracy')->assertForbidden();
});
