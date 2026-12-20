<?php

namespace App\Services\Sis\Slots\StudentTabs;

use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\Families;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\Slots\Slot;
use App\Models\Sis\StudentGuardian;

/** Family tab (SIS-03): guardians per child with rights, add or link a guardian, siblings, contact channel. */
class FamilyTab implements Slot
{
    public function key(): string
    {
        return 'family';
    }

    public function order(): int
    {
        return 20;
    }

    public function label(): string
    {
        return 'sis_students.tab_family';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof User && $subject instanceof Student
            && $viewer->can('sis_families.view') && SisPolicy::canSeeStudent($viewer, $subject);
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        $canEdit = $viewer->can('sis_families.edit');
        $family = $subject->family;
        $links = StudentGuardian::where('student_id', $subject->id)->get()->keyBy('guardian_id');
        $guardians = Guardian::where('family_id', $subject->family_id)->orWhereIn('id', $links->keys())->orderBy('id')->get();
        // Guardians of the school who are not yet linked to this child, for "link an existing guardian".
        $available = Guardian::whereNotIn('id', $links->keys())->orderBy('name')->limit(300)->get(['id', 'name', 'family_id'])
            ->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'family' => $g->family?->name]);

        return [
            'canEdit' => $canEdit,
            'family' => $family?->name,
            'preferredChannel' => $family?->preferred_channel,
            'hasPhone' => (bool) $family?->primary_phone,
            'hasEmail' => (bool) $family?->primary_email,
            'guardians' => $guardians->map(function (Guardian $g) use ($links, $canEdit) {
                $l = $links->get($g->id);

                return [
                    'id' => $g->id, 'name' => $g->name, 'phone' => $g->phone, 'email' => $g->email,
                    'linked' => (bool) $l,
                    'relationship' => $l?->relationship ?? $g->relationship,
                    'can_view' => $l ? (bool) $l->can_view : true,
                    'can_pickup' => $l ? (bool) $l->can_pickup : false,
                    'is_emergency' => $l ? (bool) $l->is_emergency : false,
                    'receives_reports' => $l ? (bool) $l->receives_reports : true,
                    'restricted' => $l ? (bool) $l->restricted : false,
                    'restricted_reason' => $canEdit ? $l?->restricted_reason : null,
                    'priority' => $l ? (int) $l->priority : 1,
                ];
            })->values(),
            'siblings' => Families::siblings($subject)->map(fn ($s) => ['id' => $s->id, 'name' => $s->fullName(), 'studentNo' => $s->student_no])->values(),
            'available' => $canEdit ? $available : [],
        ];
    }
}
