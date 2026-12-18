<?php

use App\Services\ReportBuilder;
use App\Support\Tenant;

it('runs a whitelisted definition and only returns the school\'s rows', function () {
    $a = makeSchool('rb-a');
    $b = makeSchool('rb-b');
    inSchool($a, fn () => inquiryIn($a, ['phone' => '+966500000011']));
    inSchool($a, fn () => inquiryIn($a, ['phone' => '+966500000012']));
    inSchool($b, fn () => inquiryIn($b, ['phone' => '+966500000013']));
    Tenant::set($a);

    $res = ReportBuilder::run(['dataset' => 'inquiries', 'columns' => ['ref_no', 'status'], 'filters' => ['status' => 'New']]);

    expect($res['headers'])->toBe(['ref_no', 'status'])->and($res['rows'])->toHaveCount(2);
});

it('refuses a column or a filter outside the whitelist', function () {
    $school = makeSchool('rb-bad');
    Tenant::set($school);

    expect(fn () => ReportBuilder::run(['dataset' => 'inquiries', 'columns' => ['phone']]))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn () => ReportBuilder::run(['dataset' => 'inquiries', 'columns' => ['ref_no'], 'filters' => ['parent_name' => 'x']]))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn () => ReportBuilder::run(['dataset' => 'users', 'columns' => ['email']]))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});
