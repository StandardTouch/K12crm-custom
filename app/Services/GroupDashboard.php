<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Inquiry;
use App\Models\Invoice;
use App\Models\School;
use App\Models\SeatCapacity;
use App\Models\Sis\SectionPlacement;
use App\Models\Ticket;
use App\Support\Money;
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

    /** Group totals. Money is only ever added within one currency. */
    public static function totals(Collection $rows): array
    {
        $headcounts = $rows->pluck('headcount')->filter(fn ($n) => $n !== null);

        return [
            'inquiries' => $rows->sum('inquiries'),
            'applications' => $rows->sum('applications'),
            'enrolled' => $rows->sum('enrolled'),
            'headcount' => $headcounts->isEmpty() ? null : $headcounts->sum(),
            'outstanding' => $rows->groupBy('currency')
                ->map(fn (Collection $g, string $c) => ['currency' => $c, 'display' => Money::format((int) $g->sum('outstanding'), $c)])
                ->values()->all(),
        ];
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
            'school_id' => $sid,
            'slug' => $school->slug,
            'school' => $school->name,
            'applications' => Application::withoutGlobalScopes()->where('school_id', $sid)->where('academic_year', $year)->count(),
            'headcount' => $school->sis_enabled
                ? SectionPlacement::withoutGlobalScopes()->where('school_id', $sid)->onDate(today()->toDateString())->distinct()->count('student_id')
                : null,
            'inquiries' => $inquiries,
            'enrolled' => $enrolled,
            'conversion' => $inquiries ? round($enrolled / $inquiries * 100, 1) : 0.0,
            'seats_used' => $seatsMax ? round($seatsUsed / $seatsMax * 100, 1) : 0.0,
            'outstanding' => $outstanding,
            'outstanding_display' => $school->formatMoney($outstanding),
            'currency' => $school->currency,
            'tickets_breached' => Ticket::withoutGlobalScopes()->where('school_id', $sid)->where('sla_breached', true)->whereNull('resolved_at')->count(),
        ];
    }
}
