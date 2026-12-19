<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Grade;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    $this->school = makeSchool('upexp');
    [$this->family, $this->guardian, $student] = familyIn($this->school, 'Upload');
    $this->application = inSchool($this->school, fn () => Application::create([
        'ref_no' => 'APP-UPX-1', 'student_id' => $student->id, 'family_id' => $this->family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Documents Pending',
    ]));
    $this->passport = inSchool($this->school, fn () => Document::create([
        'application_id' => $this->application->id, 'document_type_id' => DocumentType::create(['name' => 'Passport', 'requires_expiry' => true])->id,
        'file_name' => '', 'status' => 'Pending', 'version' => 0,
    ]));
});

it('asks a parent for the expiry date when the document type needs one, and saves it', function () {
    $this->actingAs($this->guardian, 'parent')->withSession(['school_id' => $this->school->id])
        ->post("/parent/documents/{$this->passport->id}/upload", ['file' => UploadedFile::fake()->create('passport.pdf', 20, 'application/pdf')])
        ->assertSessionHasErrors('expires_at');

    $this->actingAs($this->guardian, 'parent')->withSession(['school_id' => $this->school->id])
        ->post("/parent/documents/{$this->passport->id}/upload", [
            'file' => UploadedFile::fake()->create('passport.pdf', 20, 'application/pdf'),
            'expires_at' => '2030-06-30',
        ])->assertRedirect('/parent');

    $saved = inSchool($this->school, fn () => Document::find($this->passport->id));
    expect($saved->expires_at->toDateString())->toBe('2030-06-30');
});
