<?php

namespace App\Services\Sis;

use App\Models\School;
use App\Models\Sis\AcademicYear;
use App\Models\User;
use App\Support\Tenant;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Phase 5 (SIS) module switch and shared helpers. Every SIS service entry point calls assertEnabled() first.
 * Turning SIS off hides it and stops its jobs, but never deletes data.
 */
class Sis
{
    /** Whether SIS is on for a school. Defaults to the school of the current request or job. */
    public static function enabled(?School $school = null): bool
    {
        $school ??= Tenant::school();

        return (bool) $school?->sis_enabled;
    }

    /** Throws a 404 when SIS is off, so a school without SIS never hints that the pages exist. */
    public static function assertEnabled(?School $school = null): void
    {
        if (! self::enabled($school)) {
            throw new NotFoundHttpException('SIS is not enabled for this school.');
        }
    }

    public static function enable(School $school, ?User $by = null): void
    {
        $before = ['sis_enabled' => (bool) $school->sis_enabled];
        $school->forceFill(['sis_enabled' => true, 'sis_enabled_at' => now(), 'sis_enabled_by' => $by?->id])->save();
        self::ensureRoles($school);
        SisAudit::record('sis.enable', $school, $before, ['sis_enabled' => true], 'ui', $by);
    }

    /**
     * Schools created before Phase 5 have no SIS permissions or roles. Adds them without touching anything else:
     * SIS permissions are given to the built-in roles that should hold them, and the new SIS roles are created.
     */
    public static function ensureRoles(School $school): void
    {
        $sisPermissions = array_values(array_filter(\App\Support\Access::allPermissions(), fn ($p) => str_starts_with($p, 'sis')));
        foreach ($sisPermissions as $name) {
            \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $registrar = app(\Spatie\Permission\PermissionRegistrar::class);
        $previousTeam = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($school->id);
        try {
            foreach (\App\Support\Access::ROLES as $roleName => $abilities) {
                $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web', 'school_id' => $school->id]);
                $wanted = array_values(array_intersect(\App\Support\Access::expand($abilities), $sisPermissions));
                if ($wanted) {
                    $role->givePermissionTo($wanted);
                }
            }
        } finally {
            $registrar->setPermissionsTeamId($previousTeam);
            $registrar->forgetCachedPermissions();
        }
    }

    /** Turns SIS off. The enabled date and who turned it on stay, and no data is removed. */
    public static function disable(School $school, ?User $by = null): void
    {
        $before = ['sis_enabled' => (bool) $school->sis_enabled];
        $school->forceFill(['sis_enabled' => false])->save();
        SisAudit::record('sis.disable', $school, $before, ['sis_enabled' => false], 'ui', $by);
    }

    /**
     * Runs $fn once per school with SIS on, with the tenant set to that school. Used by scheduled jobs.
     * The tenant that was set before is put back afterwards.
     */
    public static function forEachEnabledSchool(callable $fn): void
    {
        foreach (School::where('sis_enabled', true)->orderBy('id')->get() as $school) {
            $previous = Tenant::school();
            Tenant::set($school);
            try {
                $fn($school);
            } finally {
                $previous ? Tenant::set($previous) : Tenant::clear();
            }
        }
    }

    /**
     * The academic year in force for a campus: an active year for that campus, else an active year
     * that covers all campuses. Null when none is active.
     */
    public static function currentYear(?int $campusId = null): ?AcademicYear
    {
        self::assertEnabled();

        $query = AcademicYear::query()->where('status', 'active');
        if ($campusId !== null) {
            $query->where(fn ($q) => $q->where('campus_id', $campusId)->orWhereNull('campus_id'))
                ->orderByRaw('campus_id IS NULL');
        } else {
            $query->orderByRaw('campus_id IS NULL DESC');
        }

        return $query->first();
    }

    /**
     * The SIS year an application's intake maps to. applications.academic_year is the calendar year the school
     * year starts in (2027 = 2027-2028), the same rule section imports and the demo use for sections.academic_year.
     * Active or draft years only; a campus year wins over an all-campus year, and active wins over draft.
     */
    public static function yearForIntake(int $campusId, int $intakeYear): ?AcademicYear
    {
        self::assertEnabled();

        return AcademicYear::query()->whereIn('status', ['active', 'draft'])
            ->whereYear('starts_on', $intakeYear)
            ->where(fn ($q) => $q->where('campus_id', $campusId)->orWhereNull('campus_id'))
            ->orderByRaw('campus_id IS NULL')
            ->orderByRaw("status = 'active' DESC")
            ->first();
    }
}
