<?php

use App\Models\Application;
use App\Models\ApplicationForm;
use App\Models\Campus;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Grade;
use App\Models\Message;
use App\Models\ReferenceRequest;
use App\Services\References;
use App\Support\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->school = makeSchool('refs');
    $this->other = makeSchool('refs-other');
    $this->officer = staffIn($this->school, 'Admissions officer');
    $this->manager = staffIn($this->school, 'Admissions manager', 'mgr@refs.test');
    $this->reviewer = staffIn($this->school, 'Academic reviewer', 'rev@refs.test');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    [$this->family, $this->guardian, $student] = familyIn($this->school, 'Ref');
    $this->application = Application::create([
        'ref_no' => 'APP-R-1', 'student_id' => $student->id, 'family_id' => $this->family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Under Review',
    ]);
    $this->passport = DocumentType::create(['name' => 'Passport']);
    Tenant::clear();
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(null);
});

/** Sends a request as the officer and returns the link token taken from the email. */
function sendReference($test, string $email = 'ref@example.test'): string
{
    $test->actingAs($test->officer)->withSession($test->session)
        ->post('/applications/'.$test->application->id.'/references', ['referee_name' => 'Dr Salma', 'referee_email' => $email])
        ->assertRedirect();

    $body = inSchool($test->school, fn () => Message::where('to_address', $email)->latest('id')->value('body'));
    preg_match('#/references/([A-Za-z0-9]{48})#', $body, $m);

    return $m[1];
}

function answersFor(): array
{
    return collect(References::QUESTIONS)->mapWithKeys(fn ($q) => [$q['key'] => 'Answer for '.$q['key']])->all();
}

it('emails the referee a link, and keeps only a hash of the token', function () {
    $token = sendReference($this);

    $stored = inSchool($this->school, fn () => ReferenceRequest::first());
    expect($stored->token_hash)->toBe(hash('sha256', $token))
        ->and($stored->token_hash)->not->toBe($token)
        ->and($stored->status)->toBe('Sent')
        ->and((int) $stored->sent_at->diffInDays($stored->expires_at))->toBe(21);
});

it('shows the referee page for a live link, and 404 for a wrong or expired one', function () {
    $token = sendReference($this);

    $this->get('/s/refs/references/'.$token)->assertOk();
    $this->get('/s/refs/references/'.str_repeat('a', 48))->assertNotFound();

    inSchool($this->school, fn () => ReferenceRequest::query()->update(['expires_at' => now()->subDay()]));
    $this->get('/s/refs/references/'.$token)->assertNotFound();
});

it('takes the answers and an optional letter as a confidential document, and then the link is closed', function () {
    $token = sendReference($this);

    $this->post('/s/refs/references/'.$token, ['answers' => ['relationship' => 'Two years']])->assertSessionHasErrors('answers');

    $this->post('/s/refs/references/'.$token, [
        'answers' => answersFor(),
        'letter' => UploadedFile::fake()->create('letter.pdf', 20, 'application/pdf'),
    ])->assertRedirect();

    $ref = inSchool($this->school, fn () => ReferenceRequest::first());
    $letter = inSchool($this->school, fn () => Document::with('documentType')->find($ref->letter_document_id));
    expect($ref->status)->toBe('Submitted')
        ->and($ref->answers['strengths'])->toBe('Answer for strengths')
        ->and($letter->documentType->is_confidential)->toBeTrue()
        ->and(Storage::disk('local')->exists($letter->storage_path))->toBeTrue();

    $this->get('/s/refs/references/'.$token)->assertNotFound();
});

it('keeps the letter from parents and from staff without documents.view_confidential', function () {
    $token = sendReference($this);
    $this->post('/s/refs/references/'.$token, [
        'answers' => answersFor(), 'letter' => UploadedFile::fake()->create('letter.pdf', 20, 'application/pdf'),
    ])->assertRedirect();

    $letterId = inSchool($this->school, fn () => ReferenceRequest::first()->letter_document_id);

    $this->actingAs($this->guardian, 'parent')->withSession($this->session)->get('/parent')
        ->assertOk()->assertInertia(fn ($page) => $page->has('children.0.applications.0.documents', 0));

    $this->actingAs($this->officer)->withSession($this->session)->get('/documents/'.$letterId.'/file')->assertNotFound();
    $this->actingAs($this->manager)->withSession($this->session)->get('/documents/'.$letterId.'/file')->assertOk();
});

it('sends one reminder after five days, and not before', function () {
    sendReference($this);
    $inFour = now()->addDays(4);
    $inSix = now()->addDays(6);

    $early = inSchool($this->school, fn () => References::remind($inFour));
    $late = inSchool($this->school, fn () => References::remind($inSix));
    $again = inSchool($this->school, fn () => References::remind($inSix));

    expect($early)->toBe(0)->and($late)->toBe(1)->and($again)->toBe(0);
});

it('lets only users with applications.edit ask for a reference', function () {
    $this->actingAs($this->reviewer)->withSession($this->session)
        ->post('/applications/'.$this->application->id.'/references', ['referee_name' => 'X', 'referee_email' => 'x@example.test'])
        ->assertForbidden();
});

it('does not open a link on another school\'s page', function () {
    $token = sendReference($this);

    $this->get('/s/refs-other/references/'.$token)->assertNotFound();
});
