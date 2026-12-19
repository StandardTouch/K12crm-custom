<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Grade;
use App\Services\DocumentFiles;
use App\Support\Tenant;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->school = makeSchool('files');
    $this->officer = staffIn($this->school, 'Admissions officer');
    $this->manager = staffIn($this->school, 'Admissions manager', 'mgr@files.test');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    [$family, , $student] = familyIn($this->school, 'Files');
    $this->application = Application::create([
        'ref_no' => 'APP-F-1', 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Documents Pending',
    ]);
    $this->plain = DocumentType::create(['name' => 'Birth certificate']);
    $this->secret = DocumentType::create(['name' => 'Medical report', 'is_confidential' => true]);
    Tenant::clear();
});

function fileDoc($test, DocumentType $type, ?string $path, string $name = 'scan.pdf'): Document
{
    if ($path) {
        Storage::disk('local')->put($path, 'file-'.$name);
    }

    return inSchool($test->school, fn () => Document::create([
        'application_id' => $test->application->id, 'document_type_id' => $type->id,
        'file_name' => $name, 'status' => 'Pending', 'storage_path' => $path,
    ]));
}

it('previews a file inline for staff with documents.view', function () {
    $doc = fileDoc($this, $this->plain, 'documents/files/a.pdf');

    $this->actingAs($this->officer)->withSession($this->session)->get('/documents/'.$doc->id.'/file')
        ->assertOk()
        ->assertHeader('Content-Disposition', 'inline; filename="scan.pdf"');
});

it('does not preview a document with no stored file', function () {
    $doc = fileDoc($this, $this->plain, null);

    $this->actingAs($this->officer)->withSession($this->session)->get('/documents/'.$doc->id.'/file')->assertNotFound();
});

it('keeps confidential files from staff without documents.view_confidential', function () {
    $doc = fileDoc($this, $this->secret, 'documents/files/m.pdf', 'medical.pdf');

    $this->actingAs($this->officer)->withSession($this->session)->get('/documents/'.$doc->id.'/file')->assertNotFound();
    $this->actingAs($this->manager)->withSession($this->session)->get('/documents/'.$doc->id.'/file')->assertOk();
});

it('builds a ZIP of only the files the user may see', function () {
    fileDoc($this, $this->plain, 'documents/files/b.pdf', 'birth.pdf');
    fileDoc($this, $this->secret, 'documents/files/m.pdf', 'medical.pdf');
    fileDoc($this, $this->plain, null, 'missing.pdf');

    $app = inSchool($this->school, fn () => Application::find($this->application->id));
    [$path, $name] = inSchool($this->school, fn () => DocumentFiles::zip($app, $this->officer));

    $zip = new ZipArchive();
    expect($zip->open($path))->toBeTrue()
        ->and($zip->numFiles)->toBe(1)
        ->and($zip->getNameIndex(0))->toBe('Birth certificate - birth.pdf')
        ->and($name)->toEndWith('documents.zip');
    $zip->close();
    @unlink($path);
});

it('keeps files inside their own school', function () {
    $other = makeSchool('files-other');
    $otherOfficer = staffIn($other, 'Admissions officer', 'x@files-other.test');
    $doc = fileDoc($this, $this->plain, 'documents/files/c.pdf');

    $this->actingAs($otherOfficer)->withSession(['school_id' => $other->id])->get('/documents/'.$doc->id.'/file')->assertNotFound();
});
