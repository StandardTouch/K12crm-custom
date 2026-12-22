<?php

namespace App\Services;

use App\Models\EducationGroup;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Platform only. The group admin list (education_group_admins) is the source of truth;
 * per-school Group administrator roles are a mirror.
 */
class GroupAdmins
{
    public static function assign(EducationGroup $group, User $user, User $actor): void
    {
        DB::transaction(function () use ($group, $user, $actor) {
            $group->admins()->syncWithoutDetaching([$user->id => ['added_by' => $actor->id]]);
            foreach ($group->schools()->get() as $school) {
                self::grant($user, $school);
            }
        });
    }

    public static function remove(EducationGroup $group, User $user): void
    {
        DB::transaction(function () use ($group, $user) {
            $group->admins()->detach($user->id);
            foreach ($group->schools()->get() as $school) {
                self::revoke($user, $school);
            }
        });
    }

    /** Call after a school is created or moved to another group. */
    public static function syncSchool(School $school, ?int $previousGroupId = null): void
    {
        DB::transaction(function () use ($school, $previousGroupId) {
            if ($previousGroupId && $previousGroupId !== (int) $school->education_group_id) {
                $keep = DB::table('education_group_admins')->where('education_group_id', $school->education_group_id)->pluck('user_id')->all();
                foreach (EducationGroup::find($previousGroupId)?->admins ?? [] as $user) {
                    if (! in_array($user->id, $keep)) {
                        self::revoke($user, $school);
                    }
                }
            }

            foreach (EducationGroup::find($school->education_group_id)?->admins ?? [] as $user) {
                self::grant($user, $school);
            }
        });
    }

    private static function grant(User $user, School $school): void
    {
        if ($user->email_unproven && ! $school->is_demo) {
            return; // added again, with an emailed link, from the group's admin list
        }
        self::withTeam($school->id, function () use ($user, $school) {
            $user->unsetRelation('roles');

            // A deactivated member comes back with the group role only, not with the roles they had before.
            $member = DB::table('school_user')->where('school_id', $school->id)->where('user_id', $user->id)->first();
            if ($member && ! $member->active) {
                $user->syncRoles([]);
                DB::table('school_user')->where('school_id', $school->id)->where('user_id', $user->id)
                    ->update(['active' => true, 'deactivated_at' => null, 'deactivated_by' => null, 'updated_at' => now()]);
            } elseif (! $member) {
                $user->allSchools()->attach($school->id);
            }

            $user->assignRole(Role::where('name', 'Group administrator')->where('school_id', $school->id)->firstOrFail());
            $user->unsetRelation('roles');
        });
    }

    private static function revoke(User $user, School $school): void
    {
        self::withTeam($school->id, function () use ($user, $school) {
            $user->unsetRelation('roles');
            $role = Role::where('name', 'Group administrator')->where('school_id', $school->id)->first();
            if ($role && $user->hasRole($role)) {
                $user->removeRole($role);
                $user->unsetRelation('roles');
                if ($user->roles()->count() === 0) {
                    $user->allSchools()->detach($school->id);
                }
            }
            $user->unsetRelation('roles');
        });
    }

    private static function withTeam(int $schoolId, callable $fn): void
    {
        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($schoolId);
        try {
            $fn();
        } finally {
            $registrar->setPermissionsTeamId($previous);
        }
    }
}
