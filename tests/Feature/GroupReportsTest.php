<?php

use App\Models\Inquiry;
use App\Models\School;
use App\Services\ReportBuilder;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('group-a');
    $this->other = makeSchool('group-b');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->group = staffIn($this->school, 'Group administrator', 'group@group-a.test');
    $this->finance = staffIn($this->school, 'Finance officer', 'fin@group-a.test');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    Inquiry::create(['parent_name' => 'A1', 'child_name' => 'A1', 'ref_no' => 'INQ-A1', 'source' => 'Website']);
    Tenant::set($this->other);
    Inquiry::create(['parent_name' => 'B1', 'child_name' => 'B1', 'ref_no' => 'INQ-B1', 'source' => 'Instagram']);
    Inquiry::create(['parent_name' => 'B2', 'child_name' => 'B2', 'ref_no' => 'INQ-B2', 'source' => 'Website']);
    Tenant::clear();
});

it('runs a report across every school with a school column, and keeps the tenant afterwards', function () {
    Tenant::set($this->school);
    $result = ReportBuilder::runForGroup(['dataset' => 'inquiries', 'columns' => ['ref_no', 'source']]);

    $names = collect([$this->school, $this->other])->pluck('name')->sort()->values()->all();

    expect($result['headers'])->toBe(['School', 'ref_no', 'source'])
        ->and(collect($result['rows'])->pluck(0)->unique()->sort()->values()->all())->toBe($names)
        ->and(count($result['rows']))->toBe(3)
        ->and(Tenant::id())->toBe($this->school->id);
    Tenant::clear();
});

it('needs group.view for the group scope, and school scope stays as it was', function () {
    $this->actingAs($this->finance)->withSession($this->session)
        ->get('/report-builder/csv?dataset=inquiries&columns=ref_no&scope=group')->assertForbidden();

    $this->actingAs($this->finance)->withSession($this->session)
        ->get('/report-builder/csv?dataset=payments&columns=method')->assertOk();
    $this->actingAs($this->finance)->withSession($this->session)
        ->get('/report-builder/csv?dataset=inquiries&columns=ref_no')->assertForbidden();

    $response = $this->actingAs($this->group)->withSession($this->session)
        ->get('/report-builder/csv?dataset=inquiries&columns=ref_no,source&scope=group');
    $response->assertOk();
    expect($response->streamedContent())->toContain('School');
});
