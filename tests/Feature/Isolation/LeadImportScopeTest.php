<?php

use App\Models\Campus;
use App\Models\Grade;
use App\Models\Inquiry;
use App\Services\LeadImport;
use App\Support\Tenant;
use Illuminate\Support\Facades\Storage;

function scopedLeadCsv(string $content): string
{
    $path = tempnam(sys_get_temp_dir(), 'scoped-lead').'.csv';
    file_put_contents($path, $content);

    return $path;
}

beforeEach(function () {
    Storage::fake('local');
    $this->a = makeSchool('lead-scope-a');
    $this->b = makeSchool('lead-scope-b');
    $this->aCampus = inSchool($this->a, fn () => Campus::query()->where('name', 'Main')->value('id'));
    $this->aGrade = inSchool($this->a, fn () => Grade::query()->where('name', 'Grade 3')->value('id'));
    $this->bCampus = inSchool($this->b, fn () => Campus::query()->value('id'));
});

it('ignores campus_id and grade_id columns and maps grade and campus by name inside the school', function () {
    Tenant::set($this->a);
    $csv = "parent_name,child_name,phone,grade,campus,campus_id,grade_id\n"
        ."Ali,Sara,0500000201,grade 3,main,{$this->bCampus},999\n";
    $id = LeadImport::store(scopedLeadCsv($csv), $this->a->id);
    $preview = LeadImport::preview($id, $this->a->id);

    expect($preview['rows'][0]['status'])->toBe('New')
        ->and($preview['rows'][0]['data']['grade_id'])->toBe($this->aGrade)
        ->and($preview['rows'][0]['data']['campus_id'])->toBe($this->aCampus)
        ->and($preview['rows'][0]['data'])->not->toHaveKey('grade');

    expect(LeadImport::confirm($id, $this->a->id)['created'])->toBe(1);

    $lead = Inquiry::where('child_name', 'Sara')->first();
    expect($lead->grade_id)->toBe($this->aGrade)
        ->and($lead->campus_id)->toBe($this->aCampus);
    Tenant::clear();
});

it('rejects an unknown grade name with a translated reason', function () {
    Tenant::set($this->a);
    $csv = "parent_name,child_name,phone,grade\nAli,Sara,0500000202,Grade 99\n";
    $preview = LeadImport::preview(LeadImport::store(scopedLeadCsv($csv), $this->a->id), $this->a->id);

    expect($preview['counts']['Rejected'])->toBe(1)
        ->and($preview['rows'][0]['reason'])->toBe(__('lead_import.unknown_grade', ['value' => 'Grade 99']));
    Tenant::clear();
});

it('rejects an unknown campus name, so a grade from another school never sneaks in', function () {
    Tenant::set($this->a);
    $csv = "parent_name,child_name,phone,campus\nAli,Sara,0500000203,Nowhere\n";
    $preview = LeadImport::preview(LeadImport::store(scopedLeadCsv($csv), $this->a->id), $this->a->id);

    expect($preview['rows'][0]['reason'])->toBe(__('lead_import.unknown_campus', ['value' => 'Nowhere']));
    Tenant::clear();
});

it('rejects a child date of birth that is not a past date, and stores a valid one as Y-m-d', function () {
    Tenant::set($this->a);
    $csv = "parent_name,child_name,phone,child_dob\n"
        ."Ali,Future,0500000204,2999-01-01\n"
        ."Nour,Past,0500000205,2018-05-01\n";
    $preview = LeadImport::preview(LeadImport::store(scopedLeadCsv($csv), $this->a->id), $this->a->id);

    expect($preview['rows'][0]['reason'])->toBe(__('lead_import.bad_dob'))
        ->and($preview['rows'][1]['status'])->toBe('New')
        ->and($preview['rows'][1]['data']['child_dob'])->toBe('2018-05-01');
    Tenant::clear();
});
