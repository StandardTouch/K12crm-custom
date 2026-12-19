<?php

use App\Models\Inquiry;
use App\Services\LeadImport;
use App\Support\Tenant;
use Illuminate\Support\Facades\Storage;

function csvFile(string $content): string
{
    $path = tempnam(sys_get_temp_dir(), 'leads').'.csv';
    file_put_contents($path, $content);

    return $path;
}

it('previews a CSV, rejects bad rows, flags duplicates, and writes nothing until confirm', function () {
    Storage::fake('local');
    $school = makeSchool('import-a');
    Tenant::set($school);
    inquiryIn($school, ['phone' => '+971501112222', 'child_name' => 'Existing Child']);

    $csv = "parent_name,child_name,phone,email\n"
        ."Amal,Layla,0501234567,amal@example.test\n"     // new
        ."Hind,Existing Child,+971501112222,\n"          // duplicate of an existing lead
        ."Nour,,0509999999,\n"                           // missing child name
        ."Samir,Omar,,not-an-email\n"                    // bad email and no phone
        ."Amal,Layla,0501234567,amal@example.test\n";    // repeated in this file
    $id = LeadImport::store(csvFile($csv), $school->id);

    $preview = LeadImport::preview($id, $school->id);

    expect($preview['counts'])->toBe(['New' => 1, 'Duplicate' => 2, 'Rejected' => 2])
        ->and(Inquiry::count())->toBe(1);
});

it('confirm creates the new leads silently, and running it again creates nothing', function () {
    Storage::fake('local');
    $school = makeSchool('import-b');
    Tenant::set($school);
    $id = LeadImport::store(csvFile("parent_name,child_name,phone\nAmal,Layla,0501234567\n"), $school->id);

    expect(LeadImport::confirm($id, $school->id)['created'])->toBe(1);
    expect(LeadImport::confirm($id, $school->id)['created'])->toBe(0);

    expect(Inquiry::where('source', 'import')->count())->toBe(1)
        ->and(\App\Models\Message::where('channel', 'email')->count())->toBe(0);
});

it('lets staff upload, preview and confirm through the screens', function () {
    Storage::fake('local');
    $school = makeSchool('import-screens');
    $staff = staffIn($school, 'Admissions officer');
    Tenant::set($school);
    $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('leads.csv', "parent_name,child_name,phone\nAmal,Layla,0501234567\n");

    $this->actingAs($staff)->withSession(['school_id' => $school->id])->post('/inquiries/import', ['file' => $file])->assertRedirect();
    $id = collect(Storage::disk('local')->files("imports/{$school->id}"))->first();
    $importId = pathinfo($id, PATHINFO_FILENAME);

    $this->actingAs($staff)->withSession(['school_id' => $school->id])->post("/inquiries/import/{$importId}/confirm")->assertRedirect('/inquiries');
    expect(Inquiry::where('source', 'import')->count())->toBe(1);
});
