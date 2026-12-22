<?php

namespace App\Services\Sis\Slots\ParentSections;

use App\Models\Guardian;
use App\Models\Sis\ConsentResponse;
use App\Models\Sis\DocumentRequest;
use App\Models\Sis\SchoolLetter;
use App\Models\Student;
use App\Services\Sis\FamilyWorkflows;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\SisPolicy;

/** Parent child page section: things to book, sign or upload, and the letters for this child. */
class FamilyTasksSection implements Slot
{
    public function key(): string
    {
        return 'family';
    }

    public function order(): int
    {
        return 40;
    }

    public function label(): string
    {
        return 'sis_families.parent_title';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof Guardian && $subject instanceof Student && SisPolicy::canSeeStudent($viewer, $subject);
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        $slots = FamilyWorkflows::slotsFor($subject);

        return [
            'conferences' => $slots->groupBy('event_id')->map(function ($group) use ($subject) {
                $first = $group->first();
                $bookedForChild = $group->firstWhere('student_id', $subject->id);

                return [
                    'event' => $first->event?->title,
                    'date' => $first->event?->event_date?->toDateString(),
                    'booked' => $bookedForChild ? [
                        'id' => $bookedForChild->id, 'teacher' => $bookedForChild->teacher?->name,
                        'start' => substr((string) $bookedForChild->starts_at, 0, 5), 'room' => $bookedForChild->room,
                        'canCancel' => FamilyWorkflows::canCancel($bookedForChild), 'cutoffHours' => FamilyWorkflows::cancelHours(),
                    ] : null,
                    'slots' => $bookedForChild ? [] : $group->where('booked_at', null)->values()->map(fn ($s) => [
                        'id' => $s->id, 'teacher' => $s->teacher?->name, 'start' => substr((string) $s->starts_at, 0, 5),
                        'end' => substr((string) $s->ends_at, 0, 5), 'room' => $s->room,
                    ])->all(),
                ];
            })->values(),
            'consents' => ConsentResponse::with('form:id,title,body_en,body_ar,due_on')
                ->where('student_id', $subject->id)->where('status', 'pending')->get()
                ->map(fn (ConsentResponse $r) => [
                    'id' => $r->id, 'title' => $r->form?->title, 'body' => $r->form?->body_en, 'bodyAr' => $r->form?->body_ar,
                    'dueOn' => $r->form?->due_on?->toDateString(),
                ])->values(),
            'documents' => DocumentRequest::where('student_id', $subject->id)->whereIn('status', ['requested', 'rejected'])->orderBy('id')->get()
                ->map(fn (DocumentRequest $d) => [
                    'id' => $d->id, 'title' => $d->title, 'instructions' => $d->instructions, 'dueOn' => $d->due_on?->toDateString(),
                    'status' => $d->status, 'reviewNote' => $d->review_note,
                ])->values(),
            'letters' => SchoolLetter::where('student_id', $subject->id)->orderByDesc('id')->limit(5)->get()
                ->map(fn (SchoolLetter $l) => [
                    'id' => $l->id, 'title' => $l->title, 'issuedOn' => $l->issued_on->toDateString(),
                    'pdfPath' => '/letters/'.$l->id.'/pdf',
                ])->values(),
            'studentId' => $subject->id,
        ];
    }
}
