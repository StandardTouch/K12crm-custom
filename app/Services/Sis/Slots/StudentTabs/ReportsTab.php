<?php

namespace App\Services\Sis\Slots\StudentTabs;

use App\Models\Sis\IssuedDocument;
use App\Models\Sis\ReportCard;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\IssuedDocuments;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\Sis;
use App\Services\Sis\SisPolicy;

/** Student profile tab: report cards (any status, for staff) and school documents, with the actions the user may take. */
class ReportsTab implements Slot
{
    public function key(): string
    {
        return 'reports';
    }

    public function order(): int
    {
        return 60;
    }

    public function label(): string
    {
        return 'sis_reports.tab_reports';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof User && $subject instanceof Student && Sis::enabled()
            && $viewer->can('sis_reports.view') && SisPolicy::canSeeStudent($viewer, $subject);
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        $cards = ReportCard::with('period:id,name')->where('student_id', $subject->id)->orderByDesc('id')->get();
        $documents = IssuedDocument::where('student_id', $subject->id)->orderByDesc('id')->get();

        return [
            'cards' => $cards->map(fn (ReportCard $c) => [
                'id' => $c->id,
                'period' => $c->period?->name,
                'status' => $c->status,
                'revision' => (int) $c->revision,
                'publishedAt' => $c->published_at?->toDateString(),
                'hasPdf' => (bool) $c->pdf_path,
            ])->values()->all(),
            'documents' => $documents->map(fn (IssuedDocument $d) => [
                'id' => $d->id,
                'type' => $d->type,
                'issuer' => $d->issuer_type,
                'number' => $d->number,
                'authorityRef' => $d->authority_ref,
                'issuedAt' => $d->issued_at?->toDateString(),
                'revokedAt' => $d->revoked_at?->toDateString(),
                'revokeReason' => $d->revoke_reason,
                'hasPdf' => IssuedDocuments::pdfPath($d) !== null,
            ])->values()->all(),
            'can' => [
                'issueTranscript' => (bool) $viewer->can('sis_reports.publish'),
                'issueLetter' => (bool) $viewer->can('sis_registrar.edit'),
                'revoke' => (bool) $viewer->can('sis_registrar.edit'),
            ],
            'studentId' => $subject->id,
        ];
    }
}
