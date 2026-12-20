<?php

namespace App\Services\Sis\Slots\ParentSections;

use App\Models\Guardian;
use App\Models\Sis\IssuedDocument;
use App\Models\Sis\ReportCard;
use App\Models\Student;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\Sis;
use App\Services\Sis\SisPolicy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/** Parent child page: published report cards and school documents, as links that expire and are checked on download. */
class ReportsSection implements Slot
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
        return $viewer instanceof Guardian && $subject instanceof Student && Sis::enabled()
            && SisPolicy::canSeeStudent($viewer, $subject);
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        $expires = Carbon::now()->addMinutes(30);

        $cards = ReportCard::with('period:id,name')->where('student_id', $subject->id)->where('status', 'published')
            ->whereNotNull('pdf_path')->orderByDesc('published_at')->get()
            ->map(fn (ReportCard $c) => [
                'id' => $c->id,
                'period' => $c->period?->name,
                'publishedAt' => $c->published_at?->toDateString(),
                'revision' => (int) $c->revision,
                'url' => URL::temporarySignedRoute('parent.sis.reports.card', $expires, ['card' => $c->id]),
            ])->values()->all();

        $documents = IssuedDocument::where('student_id', $subject->id)->whereNull('revoked_at')->whereNotNull('pdf_path')
            ->orderByDesc('issued_at')->get()
            ->map(fn (IssuedDocument $d) => [
                'id' => $d->id,
                'type' => $d->type,
                'number' => $d->number,
                'issuedAt' => $d->issued_at?->toDateString(),
                'url' => URL::temporarySignedRoute('parent.sis.reports.document', $expires, ['document' => $d->id]),
            ])->values()->all();

        return ['cards' => $cards, 'documents' => $documents];
    }
}
