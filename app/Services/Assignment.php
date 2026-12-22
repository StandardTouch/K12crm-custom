<?php

namespace App\Services;

use App\Models\AssignmentRule;
use App\Models\Inquiry;
use App\Models\User;
use App\Support\Access;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Who gets a new lead.
 * 1. The first active rule (by priority) that matches the lead, choosing the least busy of its officers who are not away.
 * 2. Otherwise, the least busy officer on the lead's campus first, then anyone in the school who is not away.
 */
class Assignment
{
    public static function forLead(Inquiry $lead): ?int
    {
        $rules = AssignmentRule::where('is_active', true)->orderBy('priority')->orderBy('id')->get();
        $available = self::availableOfficerIds($lead->school_id);

        foreach ($rules as $rule) {
            if (! $rule->matches($lead)) {
                continue;
            }
            $candidates = collect($rule->officer_ids)->intersect($available)->values();
            if ($candidates->isNotEmpty()) {
                return self::leastBusy($lead->school_id, $candidates->all());
            }
        }

        return self::next($lead->school_id, $lead->campus_id);
    }

    public static function next(int $schoolId, ?int $campusId = null): ?int
    {
        $available = self::availableOfficerIds($schoolId);
        if ($available->isEmpty()) {
            return null;
        }
        $officers = User::query()->whereIn('id', $available)->get();

        return self::leastBusy($schoolId, $officers->pluck('id')->all());
    }

    /** Officers and managers in the school who are not marked as away. */
    public static function availableOfficerIds(int $schoolId): \Illuminate\Support\Collection
    {
        $awayIds = DB::table('school_user')->where('school_id', $schoolId)->where('away_from_assignment', true)->pluck('user_id');

        return self::officerQuery($schoolId)
            ->whereNotIn('users.id', $awayIds)
            ->pluck('users.id');
    }

    /**
     * Staff who receive leads: the built-in officer and manager roles, plus any custom role that grants inquiries.assign.
     * Filters model_has_roles directly, so it does not depend on spatie's current team id.
     */
    public static function officerQuery(int $schoolId): \Illuminate\Database\Eloquent\Builder
    {
        $roleIds = Role::where('school_id', $schoolId)
            ->where(fn ($q) => $q->whereIn('name', ['Admissions officer', 'Admissions manager'])
                ->orWhere(fn ($q2) => $q2->whereNotIn('name', array_keys(Access::ROLES))
                    ->whereHas('permissions', fn ($p) => $p->where('name', 'inquiries.assign'))))
            ->pluck('id');

        return User::query()
            ->where('users.is_super_admin', false)
            ->whereHas('schools', fn ($q) => $q->where('schools.id', $schoolId))
            ->whereIn('users.id', DB::table('model_has_roles')
                ->where('model_type', User::class)
                ->whereIn('role_id', $roleIds)
                ->select('model_id'));
    }

    /** Picks the candidate with the fewest open leads. Ties go to the lower id, so the choice is stable. */
    private static function leastBusy(int $schoolId, array $candidateIds): ?int
    {
        if ($candidateIds === []) {
            return null;
        }
        $load = DB::table('inquiries')
            ->where('school_id', $schoolId)
            ->whereIn('assignee_id', $candidateIds)
            ->whereNotIn('status', ['Enrolled', 'Lost', 'Closed'])
            ->select('assignee_id', DB::raw('count(*) as open_count'))
            ->groupBy('assignee_id')
            ->pluck('open_count', 'assignee_id');

        return collect($candidateIds)->sortBy(fn ($id) => [$load[$id] ?? 0, $id])->first();
    }
}
