<?php

namespace App\Support;

use App\Models\School;

/**
 * The school the current request works in.
 *
 * Resolved lazily: staff use the school in their session (checked against their
 * memberships), parents use their guardian's school, and public routes set it from the URL slug.
 * BelongsToSchool reads it on every query.
 */
class Tenant
{
    private static ?School $school = null;
    private static bool $resolved = false;

    public static function set(?School $school): void
    {
        self::$school = $school;
        self::$resolved = true;
        self::syncTeam();
    }

    /** Keeps the spatie team (= school) in step with the tenant, so role checks use the same school. */
    private static function syncTeam(): void
    {
        if (app()->bound(\Spatie\Permission\PermissionRegistrar::class)) {
            app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(self::$school?->id);
        }
    }

    public static function school(): ?School
    {
        if (!self::$resolved) {
            self::$resolved = true;
            self::$school = self::resolveFromRequest();
            self::syncTeam();
        }

        return self::$school;
    }

    public static function id(): ?int
    {
        return self::school()?->id;
    }

    public static function clear(): void
    {
        self::$school = null;
        self::$resolved = false;
        self::syncTeam();
    }

    private static function resolveFromRequest(): ?School
    {
        if (!app()->bound('request') || !request()->hasSession(true)) {
            return null;
        }

        // Staff first, then parents, then student accounts. Each guard is checked separately, so a parent
        // session never decides the school for a staff request.
        $user = auth('web')->user();
        if ($user) {
            // The super admin in support mode works in the school they entered, with no membership.
            $supportSchool = (int) \App\Services\SupportMode::active(request());
            if ($user->is_super_admin && $supportSchool && ($school = School::find($supportSchool))) {
                return $school;
            }

            $sessionSchool = (int) session('school_id');

            // A suspended school is only returned when there is nothing else, so EnsureSchoolActive can sign out.
            return $user->schools()->where('schools.id', $sessionSchool)->whereNull('schools.suspended_at')->first()
                ?? $user->schools()->whereNull('schools.suspended_at')->orderBy('schools.id')->first()
                ?? $user->schools()->orderBy('schools.id')->first();
        }

        $guardian = auth('parent')->user();
        if ($guardian) {
            return School::find($guardian->school_id);
        }

        // Student portal accounts (SIS) carry their own school.
        $student = auth('student')->user();
        if ($student) {
            return School::find($student->school_id);
        }

        return null;
    }
}
