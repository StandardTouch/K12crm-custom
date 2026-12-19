<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Inquiry;
use App\Models\MarketingCampaign;
use App\Models\Touchpoint;
use App\Services\Attribution;
use App\Services\AttributionReport;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('attribution');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->reviewer = staffIn($this->school, 'Academic reviewer', 'rev@attribution.test');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    [$family, , $student] = familyIn($this->school, 'Attr');
    $this->enrolled = Inquiry::create(['parent_name' => 'E', 'child_name' => 'E', 'ref_no' => 'INQ-E', 'status' => 'Enrolled']);
    $this->open = Inquiry::create(['parent_name' => 'O', 'child_name' => 'O', 'ref_no' => 'INQ-O', 'status' => 'New']);

    // The enrolled lead first saw Instagram, then a Website visit, and started an application.
    Touchpoint::create(['inquiry_id' => $this->enrolled->id, 'source' => 'instagram', 'campaign' => 'Spring ads', 'touched_at' => now()->subDays(10)]);
    Touchpoint::create(['inquiry_id' => $this->enrolled->id, 'source' => 'website', 'campaign' => null, 'touched_at' => now()->subDays(2)]);
    Application::create([
        'ref_no' => 'APP-AT-1', 'student_id' => $student->id, 'family_id' => $family->id, 'inquiry_id' => $this->enrolled->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Enrolled',
    ]);
    // The open lead saw only Website.
    Touchpoint::create(['inquiry_id' => $this->open->id, 'source' => 'website', 'campaign' => null, 'touched_at' => now()->subDay()]);

    MarketingCampaign::create(['name' => 'Spring ads', 'channel' => 'email', 'spend_minor' => 100000]);
    Tenant::clear();
});

it('splits enrolment credit by the chosen model', function () {
    Tenant::set($this->school);
    $first = AttributionReport::build('first');
    $last = AttributionReport::build('last');
    $linear = AttributionReport::build('linear');

    $sourceOf = fn ($report, $name) => collect($report['sources'])->firstWhere('name', $name);

    expect($sourceOf($first, 'instagram')['enrolments'])->toBe(1.0)
        ->and($sourceOf($first, 'website')['enrolments'])->toBe(0.0)
        ->and($sourceOf($last, 'website')['enrolments'])->toBe(1.0)
        ->and($sourceOf($linear, 'instagram')['enrolments'])->toBe(0.5)
        ->and($sourceOf($linear, 'website')['enrolments'])->toBe(0.5);
    expect($linear['totals'])->toBe(['inquiries' => 2, 'applications' => 1, 'enrolments' => 1]);
    Tenant::clear();
});

it('gives the campaign its cost per enrolment from its spend', function () {
    Tenant::set($this->school);
    $report = AttributionReport::build('first');
    $campaign = collect($report['campaigns'])->firstWhere('name', 'Spring ads');

    expect($campaign['enrolments'])->toBe(1.0)
        ->and($campaign['spend_minor'])->toBe(100000)
        ->and($campaign['cost_per_enrolment_minor'])->toBe(100000);
    Tenant::clear();
});

it('falls back to linear for an unknown model and needs reports.view', function () {
    Tenant::set($this->school);
    expect(AttributionReport::build('nonsense')['model'])->toBe('linear');
    Tenant::clear();

    $this->actingAs($this->reviewer)->withSession($this->session)->get('/reports/attribution')->assertForbidden();
    $this->actingAs($this->admin)->withSession($this->session)->get('/reports/attribution?model=first')->assertOk();
});
