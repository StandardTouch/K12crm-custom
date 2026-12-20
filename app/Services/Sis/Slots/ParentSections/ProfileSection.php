<?php

namespace App\Services\Sis\Slots\ParentSections;

use App\Models\Guardian;
use App\Models\Sis\MedicalAlert;
use App\Models\Sis\PickupPerson;
use App\Models\Student;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\Slots\Slot;
use Illuminate\Support\Carbon;

/** Parent child page: contact details, pickup people (no ID numbers) and the medical alerts for this child. */
class ProfileSection implements Slot
{
    public function key(): string
    {
        return 'profile';
    }

    public function order(): int
    {
        return 10;
    }

    public function label(): string
    {
        return 'sis_parent.section_profile';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof Guardian && $subject instanceof Student && SisPolicy::canSeeStudent($viewer, $subject);
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        $today = Carbon::today();
        $family = $subject->family;

        return [
            'family' => $family?->name,
            'preferredChannel' => $family?->preferred_channel,
            'guardians' => $subject->guardians()->get()->map(fn (Guardian $g) => [
                'name' => $g->name,
                'relationship' => $g->pivot->relationship,
                'phone' => $g->phone,
                'email' => $g->email,
                'isYou' => $g->id === $viewer->id,
            ])->values(),
            'pickup' => PickupPerson::where('student_id', $subject->id)->where('active', true)->orderBy('name')->get()
                ->map(fn (PickupPerson $p) => [
                    'name' => $p->name,
                    'relation' => $p->relation,
                    'validToday' => (! $p->valid_from || $p->valid_from->lte($today)) && (! $p->valid_to || $p->valid_to->gte($today)),
                ])->values(),
            'alerts' => MedicalAlert::where('student_id', $subject->id)->where('active', true)->orderBy('id')->get()
                ->map(fn (MedicalAlert $a) => ['condition' => $a->condition, 'severity' => $a->severity, 'instructions' => $a->instructions_en])
                ->values(),
        ];
    }
}
