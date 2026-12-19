<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Grade;
use App\Services\ApplicationPdfMerger;
use App\Support\Tenant;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;

/** A small PDF with the given number of pages, made the same way the app's own PDFs are. */
function pdfWithPages(int $pages): string
{
    $pdf = new Fpdi;
    for ($i = 1; $i <= $pages; $i++) {
        $pdf->AddPage();
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->Cell(0, 10, 'Page '.$i);
    }

    return $pdf->Output('S');
}

function pageCount(string $bytes): int
{
    $path = tempnam(sys_get_temp_dir(), 'count');
    file_put_contents($path, $bytes);
    $count = (new Fpdi)->setSourceFile($path);
    @unlink($path);

    return $count;
}

beforeEach(function () {
    Storage::fake('local');
    $this->school = makeSchool('pdfmerge');
    $this->admin = staffIn($this->school, 'School administrator', 'admin@pdfmerge.test');
    $this->session = ['school_id' => $this->school->id];
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    Tenant::set($this->school);
    [$family, , $student] = familyIn($this->school, 'Merge');
    $this->application = Application::create([
        'ref_no' => 'APP-PM-1', 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Under Review',
        'answers' => ['nationality' => 'Emirati'],
    ]);
    $this->type = DocumentType::create(['name' => 'Previous school report']);
    Tenant::clear();
});

it('joins the cover page and every uploaded PDF into one file, in order', function () {
    Storage::disk('local')->put('documents/pm/report.pdf', pdfWithPages(2));
    Storage::disk('local')->put('documents/pm/transcript.pdf', pdfWithPages(1));
    $pdfs = [
        ['name' => 'Report', 'file' => 'report.pdf', 'path' => Storage::disk('local')->path('documents/pm/report.pdf')],
        ['name' => 'Transcript', 'file' => 'transcript.pdf', 'path' => Storage::disk('local')->path('documents/pm/transcript.pdf')],
    ];

    [$bytes, $failed] = ApplicationPdfMerger::merge(pdfWithPages(1), $pdfs);

    expect($failed)->toBe([])
        ->and(pageCount($bytes))->toBe(4);
});

it('adds a note page and names the file when a PDF cannot be read', function () {
    Storage::disk('local')->put('documents/pm/broken.pdf', 'this is not a pdf');
    $pdfs = [['name' => 'Broken', 'file' => 'broken.pdf', 'path' => Storage::disk('local')->path('documents/pm/broken.pdf')]];

    [$bytes, $failed] = ApplicationPdfMerger::merge(pdfWithPages(1), $pdfs);

    expect($failed)->toBe(['Broken'])
        ->and(pageCount($bytes))->toBe(2);
});

it('downloads the application as one PDF with the uploaded PDF after the cover', function () {
    Storage::disk('local')->put('documents/pm/prev.pdf', pdfWithPages(3));
    inSchool($this->school, fn () => Document::create([
        'application_id' => $this->application->id, 'document_type_id' => $this->type->id,
        'file_name' => 'prev.pdf', 'status' => 'Pending', 'storage_path' => 'documents/pm/prev.pdf',
    ]));

    $response = $this->actingAs($this->admin)->withSession($this->session)
        ->get('/applications/'.$this->application->id.'/export.pdf');

    $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $path = tempnam(sys_get_temp_dir(), 'dl');
    file_put_contents($path, $response->getContent());
    expect(pageCount(file_get_contents($path)))->toBeGreaterThanOrEqual(4);
    @unlink($path);
});
