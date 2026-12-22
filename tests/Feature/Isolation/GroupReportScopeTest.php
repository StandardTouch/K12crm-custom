<?php

use App\Models\EducationGroup;
use App\Services\ReportBuilder;
use App\Support\Tenant;

beforeEach(function () {
    $this->a = makeSchool('grp-rep-a');
    $this->a2 = makeSchool('grp-rep-a2');
    $this->c = makeSchool('grp-rep-c');
    $this->c->update(['education_group_id' => EducationGroup::create(['name' => 'Other group', 'is_demo' => true])->id]);

    $this->aInquiry = inquiryIn($this->a, ['child_name' => 'Alpha Child']);
    $this->a2Inquiry = inquiryIn($this->a2, ['child_name' => 'Alpha Two']);
    $this->cInquiry = inquiryIn($this->c, ['child_name' => 'Gamma Child']);
    $this->groupAdmin = staffIn($this->a, 'Group administrator', 'group@grp-rep-a.test');
});

it('runForGroup includes only schools in the same education group', function () {
    Tenant::set($this->a);
    $result = ReportBuilder::runForGroup(['dataset' => 'inquiries', 'columns' => ['child_name']]);
    Tenant::clear();

    $schoolsInRows = collect($result['rows'])->pluck(0)->unique()->values()->all();

    expect($schoolsInRows)->toContain($this->a->name, $this->a2->name)
        ->and($schoolsInRows)->not->toContain($this->c->name);
    expect(collect($result['rows'])->pluck(1)->all())->not->toContain('Gamma Child');
});

it('runForGroup returns no rows when no school is in context', function () {
    Tenant::clear();
    $result = ReportBuilder::runForGroup(['dataset' => 'inquiries', 'columns' => ['ref_no']]);

    expect($result['rows'])->toBe([]);
});

it('the group CSV excludes schools from other education groups', function () {
    $response = $this->actingAs($this->groupAdmin)->withSession(['school_id' => $this->a->id])
        ->get('/report-builder/csv?dataset=inquiries&columns=child_name&scope=group');

    $response->assertOk();
    $csv = $response->streamedContent();

    expect($csv)->toContain('Alpha Child')
        ->and($csv)->toContain('Alpha Two')
        ->and($csv)->not->toContain('Gamma Child')
        ->and($csv)->not->toContain($this->c->name);
});
