<?php

require_once __DIR__.'/../../Support/SisGradebookHelpers.php';

use App\Models\Sis\AuditLog;
use App\Models\Sis\ReportCard;
use App\Services\Sis\CommentDrafts;
use App\Services\Sis\ReportCards;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('local'));

/** A report card for the first student in a fixture with the AI switched on or off for report comments. */
function cdCard(array $f, bool $aiOn, array $extra = []): ReportCard
{
    return inSchool($f['school'], function () use ($f, $aiOn, $extra) {
        $f['school']->forceFill(['settings' => ['ai' => array_merge([
            'enabled' => $aiOn, 'provider' => 'anthropic', 'features' => ['sis_report_comments' => $aiOn],
        ], $extra)]])->save();
        $f['school']->refresh();
        ReportCards::generate($f['period'], $f['section'], $f['registrar']);

        return ReportCard::where('student_id', $f['students'][0]->id)->firstOrFail();
    });
}

it('asks for nothing and refuses when the AI switch or the SIS feature is off', function () {
    $f = gbReportFixture();
    $card = cdCard($f, false);
    inSchool($f['school'], function () use ($card, $f) {
        expect(fn () => CommentDrafts::draft($card, null, $f['teacher']))
            ->toThrow(\Illuminate\Validation\ValidationException::class);
    });
    $this->actingAs($f['teacher'])->withSession(['school_id' => $f['school']->id])
        ->postJson('/sis/reports/cards/'.$card->id.'/comment-draft', [])
        ->assertStatus(422);
});

it('sends only the first name, subject, band, effort and attendance to the model, and returns English and Arabic', function () {
    $f = gbReportFixture();
    [$amal] = $f['students'];
    $amal->forceFill(['preferred_name' => null])->save();
    $card = cdCard($f, true, ['anthropic_key' => 'x']);
    config(['services.anthropic.key' => 'test-key']);
    Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['text' => '{"en": "Amal is doing well.", "ar": "أمل تقدم أداء جيدا."}']]])]);

    inSchool($f['school'], function () use ($card, $f, $amal) {
        $group = $f['group'];
        $draft = CommentDrafts::draft($card, $group, $f['teacher']);

        expect($draft)->toMatchArray(['en' => 'Amal is doing well.', 'ar' => 'أمل تقدم أداء جيدا.', 'source' => 'ai']);

        expect(array_keys(CommentDrafts::facts($card, $group)))->toBe(CommentDrafts::FIELDS);
        $sent = null;
        Http::assertSent(function ($request) use (&$sent) {
            $sent = $request->body();

            return true;
        });
        expect($sent)->toContain('Amal')
            ->and($sent)->not->toContain('Gb')                       // surname
            ->and($sent)->not->toContain($amal->student_no ?? 'ZZZ')
            ->and($sent)->not->toContain((string) $amal->id);

        $log = AuditLog::where('action', 'sis.ai.comment_draft')->latest('id')->first();
        expect($log)->not->toBeNull()->and($log->source)->toBe('ai');
    });
});

it('falls back to a canned draft in both languages when the model gives no answer', function () {
    $f = gbReportFixture();
    $card = cdCard($f, true);
    config(['services.anthropic.key' => null]);

    inSchool($f['school'], function () use ($card, $f) {
        $draft = CommentDrafts::draft($card, $f['group'], $f['teacher']);
        expect($draft['source'])->toBe('template')
            ->and($draft['en'])->toContain('Amal')
            ->and($draft['ar'])->toContain('Amal');
    });
});

it('works through the endpoint for the teacher of the group and for the head, and hides the card from others', function () {
    $f = gbReportFixture();
    $card = cdCard($f, true);
    config(['services.anthropic.key' => null]);

    $this->actingAs($f['teacher'])->withSession(['school_id' => $f['school']->id])
        ->postJson('/sis/reports/cards/'.$card->id.'/comment-draft', ['class_group_id' => $f['group']->id])
        ->assertOk()->assertJsonPath('source', 'template');

    $this->actingAs($f['other'])->withSession(['school_id' => $f['school']->id])
        ->postJson('/sis/reports/cards/'.$card->id.'/comment-draft', ['class_group_id' => $f['group']->id])
        ->assertNotFound();   // the other teacher does not teach this student, so the card is out of reach

    $this->actingAs($f['head'])->withSession(['school_id' => $f['school']->id])
        ->postJson('/sis/reports/cards/'.$card->id.'/comment-draft', [])
        ->assertOk()->assertJsonStructure(['en', 'ar', 'source']);
});
