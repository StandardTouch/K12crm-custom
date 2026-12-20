<?php

namespace App\Services\Sis\Slots\ParentSections;

use App\Models\Guardian;
use App\Models\Student;
use App\Services\Sis\DocumentRequests;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\SisPolicy;

/** Parent child page: ask for a letter or certificate for this child, and see the status (SIS-39). */
class RequestsSection implements Slot
{
    public function key(): string
    {
        return 'requests';
    }

    public function order(): int
    {
        return 80;
    }

    public function label(): string
    {
        return 'sis_documents.tab';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof Guardian && $subject instanceof Student && SisPolicy::canSeeStudent($viewer, $subject);
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        /** @var Student $subject */
        return [
            'student' => ['id' => $subject->id, 'name' => $subject->fullName()],
            'types' => collect(DocumentRequests::TYPES)->map(fn ($t) => ['key' => $t, 'label' => __('sis_documents.type.'.$t)])->values(),
            'requests' => \App\Models\Sis\DocumentRequest::where('student_id', $subject->id)->orderByDesc('id')->limit(20)->get()
                ->map(fn ($r) => [
                    'id' => $r->id, 'type' => $r->type, 'status' => $r->status, 'reason' => $r->reject_reason,
                    'issued' => $r->status === 'issued', 'createdOn' => $r->created_at?->toDateString(),
                ])->values(),
        ];
    }
}
