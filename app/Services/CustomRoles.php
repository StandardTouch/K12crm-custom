<?php

namespace App\Services;

use App\Support\Access;
use App\Support\Tenant;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;

/**
 * Custom roles per school. Built-in roles (Access::ROLES) are read-only; a school copies one to change it.
 * Nobody can grant a permission they do not hold themselves.
 */
class CustomRoles
{
    public static function isBuiltIn(string $name): bool
    {
        return array_key_exists($name, Access::ROLES);
    }

    /** Roles for the current school with their permissions, built-in ones included. */
    public static function listing(): array
    {
        $schoolId = Tenant::id();

        return Role::where('school_id', $schoolId)->orderBy('name')->get()->map(fn (Role $r) => [
            'id' => $r->id,
            'name' => $r->name,
            'builtin' => self::isBuiltIn($r->name),
            'permissions' => $r->permissions->pluck('name')->sort()->values()->all(),
            'users' => $r->users()->count(),
        ])->values()->all();
    }

    /** Permissions the current user may grant: all of them for a school administrator, else only the ones they hold. */
    public static function grantable(array $requested): array
    {
        $user = Auth::guard('web')->user();

        return collect($requested)->unique()->map(function ($p) use ($user) {
            if (! in_array($p, Access::allPermissions(), true)) {
                throw new \InvalidArgumentException("Unknown permission: {$p}");
            }
            if (! $user->can($p)) {
                throw new \InvalidArgumentException("You cannot grant {$p}, because you do not have it.");
            }

            return $p;
        })->values()->all();
    }

    public static function create(string $name, array $permissions): Role
    {
        // Checked before anything is written, so a refused grant leaves no half-made role.
        $granted = self::grantable($permissions);
        $school = Tenant::school();
        $role = Role::create(['name' => $name, 'guard_name' => 'web', 'school_id' => $school->id]);
        app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($school->id);
        $role->syncPermissions($granted);

        return $role;
    }

    public static function update(Role $role, ?string $name, array $permissions): Role
    {
        $granted = self::grantable($permissions);
        if ($name !== null && $name !== $role->name) {
            $role->update(['name' => $name]);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($role->school_id);
        $role->syncPermissions($granted);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $role;
    }
}
