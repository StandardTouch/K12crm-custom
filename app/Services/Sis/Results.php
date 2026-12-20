<?php

namespace App\Services\Sis;

use App\Models\Sis\ReportCard;
use App\Models\Sis\TermResult;
use App\Models\Student;

/**
 * Read side of results. Staff see computed marks; students and parents see only what is published.
 * The student portal (lane D) and the parent sections both read from here.
 */
class Results
{
    /**
     * Published results for a student: one entry per published report card, newest first. Nothing that is still
     * a draft, in review, approved (not yet published) or withdrawn is returned.
     *
     * @return list<array{cardId: int, period: ?string, publishedAt: ?string, revision: int, results: list<array>, homeroom: array}>
     */
    public static function publishedFor(Student $student): array
    {
        Sis::assertEnabled();

        return ReportCard::with('period:id,name')->where('student_id', $student->id)->where('status', 'published')
            ->orderByDesc('published_at')->get()
            ->map(fn (ReportCard $card) => [
                'cardId' => $card->id,
                'period' => $card->period?->name,
                'publishedAt' => $card->published_at?->toDateString(),
                'revision' => (int) $card->revision,
                'results' => $card->data['results'] ?? [],
                'homeroom' => $card->data['homeroom'] ?? ['en' => null, 'ar' => null, 'effort' => null],
            ])->values()->all();
    }

    /** Computed term marks for staff views, one row per class group and period. */
    public static function termResultsFor(Student $student)
    {
        Sis::assertEnabled();

        return TermResult::with('classGroup.course.subject:id,name_en,name_ar', 'period:id,name')
            ->where('student_id', $student->id)->orderBy('grading_period_id')->get();
    }
}
