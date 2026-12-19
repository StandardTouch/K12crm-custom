<?php

use App\Models\Application;
use App\Models\ApplicationForm;
use App\Models\Campus;
use App\Models\CorrectionRequest;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Grade;
use App\Models\Message;
use App\Support\Tenant;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->school = makeSchool('fixes');
    $this->other = makeSchool('fixes-other');
    $this->officer = staffIn($this->school, 'Admissions officer');
    $this->reviewer = staffIn($this->school, 'Academic reviewer', 'rev@fixes.test');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    ApplicationForm::create([
        'name' => 'Parent form', 'audience' => 'parent', 'status' => 'published', 'version' => 1,
        'schema' => ['steps' => [['title' => 'Child', 'fields' => [
            ['key' => 'nationality', 'label' => 'Nationality'],
            ['key' => 'address', 'label' => 'Home address'],
        ]]]],
    ]);
    [$this->family, $this->guardian, $student] = familyIn($this->school, 'Fix');
    $this->application = Application::create([
        'ref_no' => 'APP-FIX-1', 'student_id' => $student->id, 'family_id' => $this->family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Application Submitted',
        'answers' => ['nationality' => 'Emirati', 'address' => 'Old Street 1'],
    ]);
    $this->passport = DocumentType::create(['name' => 'Passport']);
    Storage::disk('local')->put('documents/fix/p.pdf', 'v1');
    $this->doc = Document::create([
        'application_id' => $this->application->id, 'document_type_id' => $this->passport->id,
        'file_name' => 'passport.pdf', 'status' => 'Pending', 'version' => 1, 'storage_path' => 'documents/fix/p.pdf',
    ]);
    Tenant::clear();
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(null);
});

function openCorrection($test, array $extra = []): \Illuminate\Testing\TestResponse
{
    return $test->actingAs($test->officer)->withSession($test->session)->post('/applications/'.$test->application->id.'/corrections', array_merge([
        'fields' => ['address'], 'documents' => [$test->doc->id], 'note' => 'The address on the passport is different.',
    ], $extra));
}

it('opens a correction, moves the stage, keeps the old answer, and tells the family', function () {
    openCorrection($this)->assertRedirect();

    $app = inSchool($this->school, fn () => Application::find($this->application->id));
    $request = inSchool($this->school, fn () => CorrectionRequest::first());
    expect($app->stage)->toBe('Correction requested')
        ->and($request->status)->toBe('Open')
        ->and($request->previous_answers)->toEqual(['address' => 'Old Street 1'])
        ->and(Message::withoutGlobalScopes()->where('idempotency_key', 'like', 'correction:'.$request->id.':%')->count())->toBeGreaterThanOrEqual(1);
});

it('refuses a correction that the stage rules do not allow, and saves nothing', function () {
    inSchool($this->school, fn () => Application::find($this->application->id)->update(['stage' => 'Enrolled']));

    openCorrection($this)->assertSessionHasErrors('stage');
    expect(inSchool($this->school, fn () => CorrectionRequest::count()))->toBe(0);
});

it('does not let a user without applications.edit open a correction', function () {
    $this->actingAs($this->reviewer)->withSession($this->session)->post('/applications/'.$this->application->id.'/corrections', [
        'fields' => ['address'], 'note' => 'Please fix',
    ])->assertForbidden();
});

it('lets the parent change only the asked fields, and returns the application to Application Submitted', function () {
    openCorrection($this)->assertRedirect();
    $request = inSchool($this->school, fn () => CorrectionRequest::first());

    // Parent sends a new address and also tries to change nationality, which was not asked for.
    $this->actingAs($this->guardian, 'parent')->withSession($this->session)
        ->post('/parent/corrections/'.$request->id, ['answers' => ['address' => 'New Street 9', 'nationality' => 'Other']])
        ->assertSessionHasErrors('documents');

    // Refused: the document has not been uploaded again yet, so nothing has changed.
    $app = inSchool($this->school, fn () => Application::find($this->application->id));
    expect($app->stage)->toBe('Correction requested')
        ->and($app->answers['address'])->toBe('Old Street 1');

    inSchool($this->school, fn () => Document::find($this->doc->id)->update(['version' => 2]));
    $this->actingAs($this->guardian, 'parent')->withSession($this->session)
        ->post('/parent/corrections/'.$request->id, ['answers' => ['address' => 'New Street 9', 'nationality' => 'Other']])
        ->assertRedirect('/parent');

    inSchool($this->school, function () use ($request) {
        $app = Application::find($this->application->id);
        $fresh = CorrectionRequest::find($request->id);
        expect($app->stage)->toBe('Application Submitted')
            ->and($app->answers['address'])->toBe('New Street 9')
            ->and($app->answers['nationality'])->toBe('Emirati')
            ->and($fresh->status)->toBe('Resubmitted')
            ->and($fresh->previous_answers)->toEqual(['address' => 'Old Street 1'])
            ->and($fresh->new_answers)->toEqual(['address' => 'New Street 9']);
    });
});

it('does not let a parent from another family answer the request', function () {
    openCorrection($this)->assertRedirect();
    $request = inSchool($this->school, fn () => CorrectionRequest::first());
    [, $stranger] = inSchool($this->school, fn () => familyIn($this->school, 'Stranger'));

    $this->actingAs($stranger, 'parent')->withSession($this->session)
        ->post('/parent/corrections/'.$request->id, ['answers' => ['address' => 'X']])->assertNotFound();
});

it('keeps the application of one school separate from another', function () {
    openCorrection($this)->assertRedirect();
    expect(inSchool($this->other, fn () => CorrectionRequest::count()))->toBe(0);
});

it('asks for a correction from Under Review and returns the application there after the family resubmits', function () {
    inSchool($this->school, fn () => Application::find($this->application->id)->update(['stage' => 'Under Review']));

    openCorrection($this)->assertRedirect();
    $request = inSchool($this->school, fn () => CorrectionRequest::first());
    expect(inSchool($this->school, fn () => Application::find($this->application->id)->stage))->toBe('Correction requested')
        ->and($request->stage_before)->toBe('Under Review');

    inSchool($this->school, fn () => Document::find($this->doc->id)->update(['version' => 2]));
    $this->actingAs($this->guardian, 'parent')->withSession($this->session)
        ->post('/parent/corrections/'.$request->id, ['answers' => ['address' => 'New Street 9']])
        ->assertRedirect('/parent');

    expect(inSchool($this->school, fn () => Application::find($this->application->id)->stage))->toBe('Under Review');
});

it('asks for a correction from an offer stage too', function () {
    inSchool($this->school, fn () => Application::find($this->application->id)->update(['stage' => 'Offer Accepted']));

    openCorrection($this)->assertRedirect();

    expect(inSchool($this->school, fn () => Application::find($this->application->id)->stage))->toBe('Correction requested');
});
