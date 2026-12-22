<?php

use App\Models\School;
use App\Services\Sis\Sis;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Data only. Gives every school the new SIS permissions on its built-in roles and
 * removes sis_attendance.amend from the built-in Homeroom teacher role (it is now amend_own).
 * Custom roles are not touched. Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        $registrar = app(PermissionRegistrar::class);

        foreach (School::query()->orderBy('id')->get() as $school) {
            Sis::ensureRoles($school);

            $registrar->setPermissionsTeamId($school->id);
            $role = Role::where('name', 'Homeroom teacher')
                ->where('guard_name', 'web')
                ->where('school_id', $school->id)
                ->first();

            if ($role && $role->hasPermissionTo('sis_attendance.amend')) {
                $role->revokePermissionTo('sis_attendance.amend');
            }
        }

        $registrar->setPermissionsTeamId(null);
        $registrar->forgetCachedPermissions();
    }

    public function down(): void
    {
        // No-op: the permissions are additive, and re-granting amend to homeroom teachers would widen access.
    }
};
