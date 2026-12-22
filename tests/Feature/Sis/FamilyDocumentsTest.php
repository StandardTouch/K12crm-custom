<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Guardian;
use App\Models\Sis\DocumentRequest;
use App\Models\Sis\NoticeDelivery;
use App\Services\Sis\FamilyWorkflows;
use App\Services\Sis\LetterRequests;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

function fdFixture(): array
{
    Storage::fake('local');
    $f = s1TeacherFixture();
    $f['registrar'] = staffIn($f['school'], 'Registrar', 'reg-fd@alpha.test');
    $f['guardianA'] = inSchool($f['school'], fn () => Guardian::where('family_id', $f['a']->family_id)->firstOrFail());
    $f['guardianB'] = inSchool($f['school'], fn () => Guardian::where('family_id', $f['b']->family_id)->firstOrFail());

    return $f;
}

function fdAs($user, $school)
{
    return test()->actingAs($user, 'web')->withSession(['school_id' => $school->id]);
}

it('serves an issued letter only to its guardian through the signed link, and tells them each step', function () {
    $f = fdFixture();
    $letter = inSchool($f['school'], function () use ($f) {
        $letter = LetterRequests::request($f['guardianA'], $f['a'], 'letter', null);
        LetterRequests::decide($letter, true, null, $f['registrar']);

        return LetterRequests::issue($letter->fresh(), $f['registrar']);
    });
    inSchool($f['school'], fn () => expect(NoticeDelivery::where('kind', 'document')->count())->toBe(2));
    $url = URL::temporarySignedRoute('parent.sis.requests.file', now()->addHour(), ['letterRequest' => $letter->id]);

    test()->actingAs($f['guardianB'], 'parent')->get($url)->assertNotFound();
    test()->actingAs($f['guardianA'], 'parent')->get("/parent/sis/requests/files/{$letter->id}")->assertForbidden();
    test()->actingAs($f['guardianA'], 'parent')->get($url)->assertOk();
    @unlink($letter->issued_path);
});

it('lets staff open and review uploads, and the family re-upload until accepted', function () {
    $f = fdFixture();
    $doc = inSchool($f['school'], function () use ($f) {
        FamilyWorkflows::requestDocument(['title' => 'Passport', 'audience_type' => 'section', 'audience_ids' => [$f['sectionOne']->id]], $f['registrar']);

        return DocumentRequest::firstOrFail();
    });
    $upload = fn () => test()->actingAs($f['guardianA'], 'parent')->post("/parent/sis/document-requests/{$doc->id}/upload", ['file' => UploadedFile::fake()->create('p.pdf', 10, 'application/pdf')]);
    $base = "/sis/family-workflows/documents/{$doc->id}";

    $upload()->assertSessionHas('success');
    $upload()->assertSessionHas('success');
    fdAs($f['registrar'], $f['school'])->get("{$base}/file")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    fdAs($f['teacher'], $f['school'])->post("{$base}/review", ['decision' => 'accept'])->assertForbidden();
    fdAs($f['registrar'], $f['school'])->post("{$base}/review", ['decision' => 'reject'])->assertSessionHasErrors('reason');
    fdAs($f['registrar'], $f['school'])->post("{$base}/review", ['decision' => 'reject', 'reason' => 'Blurry'])->assertSessionHas('success');
    $upload()->assertSessionHas('success');
    fdAs($f['registrar'], $f['school'])->post("{$base}/review", ['decision' => 'accept'])->assertSessionHas('success');
    $upload()->assertSessionHasErrors('file');

    $other = s1School('beta', true);
    fdAs(staffIn($other, 'Registrar', 'r@beta.test'), $other)->get("{$base}/file")->assertNotFound();
});
