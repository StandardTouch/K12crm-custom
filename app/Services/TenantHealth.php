<?php

namespace App\Services;

use App\Models\HermesProfile;
use App\Models\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

/**
 * Health per school for the super admin. Each school gets a status (ok, watch, attention) and the reasons.
 * Signals come from data the app already keeps. Staff sign-in times and send failures are not stored per school yet,
 * so they are not checked here.
 */
class TenantHealth
{
    public const OK = 'ok';
    public const WATCH = 'watch';
    public const ATTENTION = 'attention';

    /** @return Collection<int, array{id: int, name: string, status: string, reasons: array<int, string>}> */
    public static function forSchools(): Collection
    {
        return School::withoutGlobalScopes()->orderBy('name')->get()
            ->map(fn (School $school) => self::forSchool($school))
            ->sortBy(fn (array $row) => [self::rank($row['status']), $row['name']])
            ->values();
    }

    /** @return array{id: int, name: string, status: string, reasons: array<int, string>} */
    public static function forSchool(School $school): array
    {
        $attention = [];
        $watch = [];

        $staff = StaffMembers::activeUserIds($school->id)->count();
        if ($staff === 0) {
            $attention[] = __('platform.health.no_staff');
        }

        $admins = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.school_id', $school->id)
            ->where('roles.name', 'School administrator')
            ->count();
        if ($staff > 0 && $admins === 0) {
            $watch[] = __('platform.health.no_admin');
        }

        $ai = $school->setting('ai', []) ?? [];
        $profile = HermesProfile::withoutGlobalScopes()->where('school_id', $school->id)->first();
        if (! empty($ai['enabled']) && ! $profile) {
            $watch[] = __('platform.health.ai_no_profile');
        }
        if ($profile && $profile->status === 'Needs attention') {
            $attention[] = __('platform.health.profile_attention');
        }
        if ($profile && $profile->status === 'Setting up' && $profile->created_at?->lt(now()->subDay())) {
            $watch[] = __('platform.health.profile_stuck');
        }

        if ($school->suspended_at) {
            $watch[] = __('platform.health.suspended');
        }

        $status = $attention ? self::ATTENTION : ($watch ? self::WATCH : self::OK);

        return [
            'id' => $school->id,
            'name' => $school->name,
            'status' => $status,
            'reasons' => array_values(array_merge($attention, $watch)),
        ];
    }

    private static function rank(string $status): int
    {
        return match ($status) {
            self::ATTENTION => 0,
            self::WATCH => 1,
            default => 2,
        };
    }
}
