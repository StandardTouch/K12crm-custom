<?php

use App\Models\Application;
use App\Models\ApplicationForm;
use App\Models\Campus;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Grade;
use App\Models\SensitiveAccessLog;
use App\Services\ApplicationExport;
use App\Support\Tenant;
use Illuminate\Support\Facades\Storage;

// A 1x1 PNG, so the export can embed a real image.
const TINY_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

beforeEach(function () {
    Storage::fake('local');
    $this->school = makeSchool('export');
    $this->officer = staffIn($this->school, 'Admissions officer');
    $this->admin = staffIn($this->school, 'School administrator', 'admin@export.test');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    [$family, , $student] = familyIn($this->school, 'Export');
    ApplicationForm::create([
        'name' => 'Parent form', 'audience' => 'parent', 'status' => 'published', 'version' => 1,
        'schema' => ['steps' => [['title' => 'Child', 'fields' => [
            ['key' => 'nationality', 'label' => 'Nationality'],
            ['key' => 'national_id', 'label' => 'National ID', 'sensitive' => true],
        ]]]],
    ]);
    $this->application = Application::create([
        'ref_no' => 'APP-X-1', 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Under Review',
        'answers' => ['nationality' => 'Emirati', 'national_id' => '784-1990-1234567-1'],
    ]);
    $this->passport = DocumentType::create(['name' => 'Passport']);
    $this->birth = DocumentType::create(['name' => 'Birth certificate']);
    $this->secret = DocumentType::create(['name' => 'Medical report', 'is_confidential' => true]);
    Tenant::clear();
});

function exportDoc($test, DocumentType $type, string $file, string $bytes, string $name): void
{
    Storage::disk('local')->put($file, $bytes);
    inSchool($test->school, fn () => Document::create([
        'application_id' => $test->application->id, 'document_type_id' => $type->id,
        'file_name' => $name, 'status' => 'Pending', 'storage_path' => $file,
    ]));
}

beforeEach(function () {
    // The web session sets the permission team in a real request; tests set it the same way.
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
});

it('masks sensitive answers for a user without students.view_sensitive, and logs nothing', function () {
    $app = inSchool($this->school, fn () => Application::find($this->application->id));
    $data = inSchool($this->school, fn () => ApplicationExport::data($app, $this->officer));

    $values = collect($data['steps'])->flatMap(fn ($s) => $s['rows'])->keyBy('label');
    expect($values['Nationality']['value'])->toBe('Emirati')
        ->and($values['National ID']['value'])->toBe('••••••')
        ->and(SensitiveAccessLog::withoutGlobalScopes()->count())->toBe(0);
});

it('shows and logs sensitive answers for a user who holds students.view_sensitive', function () {
    $app = inSchool($this->school, fn () => Application::find($this->application->id));
    $data = inSchool($this->school, fn () => ApplicationExport::data($app, $this->admin));

    $values = collect($data['steps'])->flatMap(fn ($s) => $s['rows'])->keyBy('label');
    expect($values['National ID']['value'])->toBe('784-1990-1234567-1')
        ->and(SensitiveAccessLog::withoutGlobalScopes()->where('field', 'export:national_id')->count())->toBe(1);
});

it('embeds image documents, lists PDFs, and leaves out confidential ones without permission', function () {
    exportDoc($this, $this->passport, 'documents/x/p.png', base64_decode(TINY_PNG), 'passport.png');
    exportDoc($this, $this->birth, 'documents/x/b.pdf', '%PDF-1.4 test', 'birth.pdf');
    exportDoc($this, $this->secret, 'documents/x/m.png', base64_decode(TINY_PNG), 'medical.png');

    $app = inSchool($this->school, fn () => Application::find($this->application->id));
    $manager = staffIn($this->school, 'Admissions manager', 'mgr@export.test');
    $officer = inSchool($this->school, fn () => ApplicationExport::data($app, $this->officer));
    $manager = inSchool($this->school, fn () => ApplicationExport::data($app, $manager));

    expect($officer['documents'])->toHaveCount(1)
        ->and($officer['documents'][0]['src'])->toStartWith('data:image/png;base64,')
        ->and(collect($officer['listed'])->pluck('note')->all())->toContain('PDF in the application ZIP: birth.pdf', 'Not included: confidential')
        ->and($manager['documents'])->toHaveCount(2);
});

it('returns a PDF to staff with applications.view, and not to a user without it', function () {
    $this->actingAs($this->officer)->withSession($this->session)->get('/applications/'.$this->application->id.'/export.pdf')
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $parent = staffIn($this->school, 'Parent', 'parent@export.test');
    $this->actingAs($parent)->withSession($this->session)->get('/applications/'.$this->application->id.'/export.pdf')->assertForbidden();
});
