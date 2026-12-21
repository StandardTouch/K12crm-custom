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

        $staff = DB::table('school_user')->where('school_id', $school->id)->count();
        if ($staff === 0) {
            $attention[] = 'No staff accounts are linked to this school.';
        }

        $admins = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.school_id', $school->id)
            ->where('roles.name', 'School administrator')
            ->count();
        if ($staff > 0 && $admins === 0) {
            $watch[] = 'No school administrator is assigned.';
        }

        $ai = $school->setting('ai', []) ?? [];
        $profile = HermesProfile::withoutGlobalScopes()->where('school_id', $school->id)->first();
        if (! empty($ai['enabled']) && ! $profile) {
            $watch[] = 'AI is on but the Hermes profile has not been created.';
        }
        if ($profile && $profile->status === 'Needs attention') {
            $attention[] = 'The Hermes profile needs attention.';
        }
        if ($profile && $profile->status === 'Setting up' && $profile->created_at?->lt(now()->subDay())) {
            $watch[] = 'The Hermes profile has been setting up for more than a day.';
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
