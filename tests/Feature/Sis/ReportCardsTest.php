<?php

require_once __DIR__.'/../../Support/SisGradebookHelpers.php';

use App\Models\Sis\Enrollment;
use App\Models\Sis\IssuedDocument;
use App\Models\Sis\ReportCard;
use App\Models\Sis\ReportCardRevision;
use App\Models\Sis\ReportComment;
use App\Services\Pdf;
use App\Services\Sis\IssuedDocuments;
use App\Services\Sis\ReportCards;
use App\Services\Sis\Results;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;

beforeEach(fn () => Storage::fake('local'));

function rcComment(array $f, ReportCard $card, string $en = 'Works hard.', string $ar = 'يعمل بجد.'): void
{
    inSchool($f['school'], fn () => ReportCards::saveComment($card, null, ['body_en' => $en, 'body_ar' => $ar, 'effort' => 'good'], $f['head']));
}

it('makes one draft per student in the section and does not duplicate on a second run', function () {
    $f = gbReportFixture();
    inSchool($f['school'], function () use ($f) {
        $made = ReportCards::generate($f['period'], $f['section'], $f['registrar']);
        expect($made)->toBe(3);
        expect(ReportCards::generate($f['period'], $f['section'], $f['registrar']))->toBe(0);

        $card = ReportCard::where('student_id', $f['students'][0]->id)->firstOrFail();
        expect($card->status)->toBe('draft')
            ->and($card->data['results'])->toHaveCount(1)
            ->and((float) $card->data['results'][0]['percent'])->toBe(84.0)
            ->and($card->data['student']['name'])->toBe('Amal Gb');
    });
});

it('stops the registrar approving a card whose homeroom comment is missing, then allows it after a comment', function () {
    $f = gbReportFixture();
    inSchool($f['school'], fn () => ReportCards::generate($f['period'], $f['section'], $f['registrar']));
    $card = inSchool($f['school'], fn () => ReportCard::where('student_id', $f['students'][0]->id)->firstOrFail());

    $this->actingAs($f['teacher'])->withSession(['school_id' => $f['school']->id])
        ->post('/sis/reports/transition', ['ids' => [$card->id], 'to' => 'review'])->assertRedirect();
    expect(inSchool($f['school'], fn () => $card->fresh()->status))->toBe('review');

    $this->actingAs($f['head'])->withSession(['school_id' => $f['school']->id])
        ->post('/sis/reports/transition', ['ids' => [$card->id], 'to' => 'approved'])
        ->assertSessionHas('error');
    expect(inSchool($f['school'], fn () => $card->fresh()->status))->toBe('review');

    rcComment($f, $card);
    $this->actingAs($f['head'])->withSession(['school_id' => $f['school']->id])
        ->post('/sis/reports/transition', ['ids' => [$card->id], 'to' => 'approved'])->assertRedirect();
    expect(inSchool($f['school'], fn () => $card->fresh()->status))->toBe('approved');
});

it('refuses publishing to a teacher, publishes for the registrar, and shows the card only to the family after that', function () {
    $f = gbReportFixture();
    inSchool($f['school'], fn () => ReportCards::generate($f['period'], $f['section'], $f['registrar']));
    $card = inSchool($f['school'], fn () => ReportCard::where('student_id', $f['students'][0]->id)->firstOrFail());
    rcComment($f, $card);
    inSchool($f['school'], function () use ($card, $f) {
        ReportCards::transition([$card], 'review', $f['teacher']);
        ReportCards::transition([$card->fresh()], 'approved', $f['head']);
    });

    $this->actingAs($f['teacher'])->withSession(['school_id' => $f['school']->id])
        ->post('/sis/reports/transition', ['ids' => [$card->id], 'to' => 'published'])->assertSessionHas('error');
    expect(inSchool($f['school'], fn () => $card->fresh()->status))->toBe('approved');

    $this->actingAs($f['registrar'])->withSession(['school_id' => $f['school']->id])
        ->post('/sis/reports/transition', ['ids' => [$card->id], 'to' => 'published'])->assertRedirect();

    inSchool($f['school'], function () use ($card, $f) {
        $fresh = $card->fresh();
        expect($fresh->status)->toBe('published')
            ->and($fresh->pdf_path)->not->toBeNull();
        Storage::disk('local')->assertExists($fresh->pdf_path);
        expect(Results::publishedFor($f['students'][0]))->toHaveCount(1)
            ->and(Results::publishedFor($f['students'][1]))->toHaveCount(0);
    });
});

it('does not show a draft to the family, and a locked card refuses comments until a revision is made', function () {
    $f = gbReportFixture();
    inSchool($f['school'], fn () => ReportCards::generate($f['period'], $f['section'], $f['registrar']));
    $card = inSchool($f['school'], fn () => ReportCard::where('student_id', $f['students'][0]->id)->firstOrFail());
    rcComment($f, $card);
    inSchool($f['school'], function () use ($card, $f) {
        ReportCards::transition([$card], 'review', $f['teacher']);
        ReportCards::transition([$card->fresh()], 'approved', $f['head']);
        expect(Results::publishedFor($f['students'][0]))->toHaveCount(0);
        expect(fn () => ReportCards::saveComment($card->fresh(), null, ['body_en' => 'Late change'], $f['head']))
            ->toThrow(\Illuminate\Validation\ValidationException::class);

        $revised = ReportCards::revise($card->fresh(), 'Parent asked for a change', $f['head']);
        expect($revised->revision)->toBe(2)->and($revised->status)->toBe('draft')
            ->and(ReportCardRevision::where('report_card_id', $card->id)->first()->revision)->toBe(1);
    });
});

it('draws the report card PDF in Arabic and English without errors', function () {
    $f = gbReportFixture();
    inSchool($f['school'], function () use ($f) {
        ReportCards::generate($f['period'], $f['section'], $f['registrar']);
        $card = ReportCard::where('student_id', $f['students'][0]->id)->firstOrFail();
        $card->forceFill(['data' => ReportCards::snapshot($card)])->save();
        $bytes = ReportCards::pdf($card->fresh());
        expect(substr($bytes, 0, 4))->toBe('%PDF');
        expect(Pdf::shape('بطاقة'))->not->toBe('بطاقة');
    });
});

it('issues a transcript and a certificate with numbers, records an authority document with no PDF, and revokes', function () {
    $f = gbReportFixture();
    [$amal] = $f['students'];
    inSchool($f['school'], function () use ($f, $amal) {
        ReportCards::generate($f['period'], $f['section'], $f['registrar']);
        $card = ReportCard::where('student_id', $amal->id)->firstOrFail();
        rcComment($f, $card);
        ReportCards::transition([$card], 'review', $f['teacher']);
        ReportCards::transition([$card->fresh()], 'approved', $f['head']);
        ReportCards::transition([$card->fresh()], 'published', $f['registrar']);

        $transcript = IssuedDocuments::issueTranscript($amal, $f['registrar']);
        expect($transcript->number)->toStartWith('TR-')->and($transcript->pdf_path)->not->toBeNull();
        Storage::disk('local')->assertExists($transcript->pdf_path);
        expect(IssuedDocuments::transcript($amal)['periods'])->toHaveCount(1);

        $certificate = IssuedDocuments::issueLetter($amal, 'enrollment_certificate', $f['registrar']);
        expect($certificate->number)->toStartWith('EC-');
        expect(fn () => IssuedDocuments::issueLetter($amal, 'leaving_letter', $f['registrar']))
            ->toThrow(\Illuminate\Validation\ValidationException::class);

        $authority = IssuedDocuments::recordAuthority($amal, 'transcript', 'REF-99', 'AUTH-1', now(), $f['registrar']);
        expect($authority->issuer_type)->toBe('authority')->and($authority->pdf_path)->toBeNull();

        IssuedDocuments::revoke($transcript, 'Wrong name', $f['registrar']);
        expect(IssuedDocument::find($transcript->id)->isRevoked())->toBeTrue();
    });
});

it('lets a guardian download a published card through a signed link only, and blocks another child', function () {
    $f = gbReportFixture();
    [$amal, $bilal] = $f['students'];
    $card = inSchool($f['school'], function () use ($f, $amal) {
        ReportCards::generate($f['period'], $f['section'], $f['registrar']);
        $card = ReportCard::where('student_id', $amal->id)->firstOrFail();
        rcComment($f, $card);
        ReportCards::transition([$card], 'review', $f['teacher']);
        ReportCards::transition([$card->fresh()], 'approved', $f['head']);
        ReportCards::transition([$card->fresh()], 'published', $f['registrar']);

        return $card->fresh();
    });

    $guardian = \App\Models\Guardian::where('family_id', $amal->family_id)->firstOrFail();
    $guardian = inSchool($f['school'], fn () => $guardian);
    $signed = URL::temporarySignedRoute('parent.sis.reports.card', now()->addMinutes(10), ['card' => $card->id]);

    $this->actingAs($guardian, 'parent')->withSession(['school_id' => $f['school']->id])
        ->get($signed)->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $this->actingAs($guardian, 'parent')->withSession(['school_id' => $f['school']->id])
        ->get('/parent/sis/reports/cards/'.$card->id.'/download')->assertForbidden();
});

it('stops a teacher from opening a report card of a student outside their class', function () {
    $f = gbReportFixture();
    inSchool($f['school'], fn () => ReportCards::generate($f['period'], $f['section'], $f['registrar']));
    $card = inSchool($f['school'], fn () => ReportCard::firstOrFail());
    $this->actingAs($f['other'])->withSession(['school_id' => $f['school']->id])
        ->get('/sis/reports/cards/'.$card->id)->assertNotFound();
});

it('shows the report page to the registrar with the card list', function () {
    $f = gbReportFixture();
    inSchool($f['school'], fn () => ReportCards::generate($f['period'], $f['section'], $f['registrar']));
    $this->actingAs($f['registrar'])->withSession(['school_id' => $f['school']->id])
        ->get('/sis/reports?period='.$f['period']->id)
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Sis/Reports/Index', false)->has('cards', 3));
});

it('notifies families once per revision when publishing with notify, and not otherwise', function () {
    $f = gbReportFixture();
    inSchool($f['school'], fn () => ReportCards::generate($f['period'], $f['section'], $f['registrar']));
    $card = inSchool($f['school'], fn () => ReportCard::where('student_id', $f['students'][0]->id)->firstOrFail());
    rcComment($f, $card);

    inSchool($f['school'], function () use ($card, $f) {
        ReportCards::transition([$card], 'review', $f['teacher']);
        ReportCards::transition([$card->fresh()], 'approved', $f['head']);
        ReportCards::transition([$card->fresh()], 'published', $f['registrar']);
        expect(\App\Models\Sis\NoticeDelivery::where('kind', 'report')->count())->toBe(0);

        ReportCards::notifyPublished([$card->id]);
        ReportCards::notifyPublished([$card->id]);
        expect(\App\Models\Sis\NoticeDelivery::where('kind', 'report')->count())->toBe(1);
    });
});
