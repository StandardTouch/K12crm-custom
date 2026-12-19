<?php

namespace App\Services;

use App\Models\Alumnus;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Inquiry;
use App\Models\Student;

/**
 * Spots a family that has been with the school before: a guardian, family or alumni record with the same
 * phone or email. Matches stay inside the school (every model is tenant-scoped).
 */
class ReturningFamily
{
    /** @return array{family: array, children: array<int, string>, alumni: array<int, string>, enrolled_children: int}|null */
    public static function for(Inquiry $lead): ?array
    {
        $phone = $lead->phone ? trim($lead->phone) : null;
        $email = $lead->email ? strtolower(trim($lead->email)) : null;
        if (! $phone && ! $email) {
            return null;
        }

        $familyIds = collect();
        if ($phone) {
            $familyIds = $familyIds->merge(Family::where('primary_phone', $phone)->pluck('id'))
                ->merge(Guardian::where('phone', $phone)->pluck('family_id'));
        }
        if ($email) {
            $familyIds = $familyIds->merge(Family::whereRaw('lower(primary_email) = ?', [$email])->pluck('id'))
                ->merge(Guardian::whereRaw('lower(email) = ?', [$email])->pluck('family_id'));
        }
        // A new lead with a known phone is linked to that family already, so the lead's own family can match too.
        // What makes a family "returning" is history: children at the school or alumni.
        $familyIds = $familyIds->filter()->unique()->values();

        $alumni = collect();
        if ($email) {
            $alumni = $alumni->merge(Alumnus::whereRaw('lower(contact_email) = ?', [$email])->pluck('name'));
        }
        $alumni = $alumni->merge(Alumnus::whereIn('family_id', $familyIds)->pluck('name'))->unique()->values();

        $students = $familyIds->isNotEmpty() ? Student::whereIn('family_id', $familyIds)->get() : collect();
        if ($students->isEmpty() && $alumni->isEmpty()) {
            return null;
        }

        $family = $students->isNotEmpty() ? Family::find($students->first()->family_id) : Family::find($familyIds->first());

        return [
            'family' => ['id' => $family?->id, 'name' => $family?->name],
            'children' => $students->map(fn ($s) => $s->fullName())->values()->all(),
            'alumni' => $alumni->all(),
            'enrolled_children' => $students->count(),
        ];
    }
}
