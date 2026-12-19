<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Services\AiReport;
use App\Services\GovExport;
use App\Support\Tenant;

it('maps plain questions to whitelisted report definitions', function () {
    expect(AiReport::fromQuestion('How many open tickets are past SLA?')['filters'])->toBe(['status' => 'Open'])
        ->and(AiReport::fromQuestion('how many enrolled in 2027')['filters'])->toBe(['stage' => 'Enrolled', 'academic_year' => '2027'])
        ->and(AiReport::fromQuestion('leads from whatsapp')['filters'])->toBe(['source' => 'whatsapp'])
        ->and(AiReport::fromQuestion('payments this month')['dataset'])->toBe('payments')
        ->and(AiReport::fromQuestion('what is the weather'))->toBeNull();
});

it('only exports enrolled applications of the current school, with the year filter', function () {
    $school = makeSchool('gov-a');
    $other = makeSchool('gov-b');
    foreach ([[$school, 'Enrolled', 2027], [$school, 'Offer Sent', 2027], [$school, 'Enrolled', 2028], [$other, 'Enrolled', 2027]] as [$s, $stage, $year]) {
        Tenant::set($s);
        [$family, , $student] = familyIn($s, 'Gov'.random_int(1, 99999));
        Application::create([
            'ref_no' => 'APP-G-'.random_int(1, 999999), 'student_id' => $student->id, 'family_id' => $family->id,
            'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => $year, 'stage' => $stage,
        ]);
    }
    Tenant::set($school);

    $all = GovExport::enrolled();
    $y2027 = GovExport::enrolled(2027);

    expect($all['headers'])->toHaveCount(count(GovExport::LAYOUT))
        ->and($all['rows'])->toHaveCount(2)
        ->and($y2027['rows'])->toHaveCount(1);
});

it('serves the government export as a BOM CSV named format to confirm', function () {
    $school = makeSchool('gov-c');
    $admin = staffIn($school, 'Admissions manager');
    Tenant::set($school);

    $response = $this->actingAs($admin, 'web')->get('/reports/gov-export.csv');

    $response->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('format-to-confirm');
    expect(substr($response->streamedContent(), 0, 3))->toBe("\xEF\xBB\xBF");
});

it('opens the mapped report on the builder from a plain question', function () {
    $school = makeSchool('ask-a');
    $admin = staffIn($school, 'School administrator');
    Tenant::set($school);

    $response = $this->actingAs($admin, 'web')->get('/report-builder/ask?question='.urlencode('how many open tickets'));

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('dataset=tickets')->toContain('status=Open');
});
