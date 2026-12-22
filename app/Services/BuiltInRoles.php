<?php

namespace App\Services;

use App\Models\School;
use App\Support\Access;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Creates or re-syncs the built-in roles of one school from Access::ROLES. Custom roles are left alone. */
class BuiltInRoles
{
    public static function sync(School $school): void
    {
        foreach (Access::allPermissions() as $n) {
            Permission::firstOrCreate(['name' => $n, 'guard_name' => 'web']);
        }

        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($school->id);
        try {
            foreach (Access::ROLES as $name => $patterns) {
                Role::firstOrCreate(['name' => $name, 'guard_name' => 'web', 'school_id' => $school->id])
                    ->syncPermissions(Access::expand($patterns));
            }
        } finally {
            $registrar->setPermissionsTeamId($previous);
            $registrar->forgetCachedPermissions();
        }
    }
}
