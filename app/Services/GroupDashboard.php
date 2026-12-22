<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Inquiry;
use App\Models\Invoice;
use App\Models\School;
use App\Models\SeatCapacity;
use App\Models\Ticket;
use Illuminate\Support\Collection;

/**
 * One row per school in the group. Each school's numbers are counted inside that school only,
 * so a group view never mixes records between schools.
 */
class GroupDashboard
{
    /** @return Collection<int, array<string, mixed>> */
    public static function forGroup(int $educationGroupId, int $year): Collection
    {
        return School::withoutGlobalScopes()->where('education_group_id', $educationGroupId)->orderBy('name')->get()
            ->map(fn (School $school) => self::forSchool($school, $year));
    }

    public static function forSchool(School $school, int $year): array
    {
        $sid = $school->id;
        $inquiries = Inquiry::withoutGlobalScopes()->where('school_id', $sid)->count();
        $enrolled = Application::withoutGlobalScopes()->where('school_id', $sid)->where('academic_year', $year)->where('stage', 'Enrolled')->count();
        $seatsMax = (int) SeatCapacity::withoutGlobalScopes()->where('school_id', $sid)->where('academic_year', $year)->sum('max_seats');
        $seatsUsed = (int) SeatCapacity::withoutGlobalScopes()->where('school_id', $sid)->where('academic_year', $year)->sum('enrolled');

        $outstanding = (int) Invoice::withoutGlobalScopes()->where('school_id', $sid)->where('status', 'Unpaid')->sum('total_minor');

        return [
            'school' => $school->name,
            'inquiries' => $inquiries,
            'enrolled' => $enrolled,
            'conversion' => $inquiries ? round($enrolled / $inquiries * 100, 1) : 0.0,
            'seats_used' => $seatsMax ? round($seatsUsed / $seatsMax * 100, 1) : 0.0,
            'outstanding' => $outstanding,
            'outstanding_display' => \App\Support\Money::format($outstanding, $school->currency),
            'currency' => $school->currency,
            'tickets_breached' => Ticket::withoutGlobalScopes()->where('school_id', $sid)->where('sla_breached', true)->whereNull('resolved_at')->count(),
        ];
    }
}
