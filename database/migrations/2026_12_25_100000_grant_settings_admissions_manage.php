<?php

use App\Support\Access;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Gives existing school roles the new settings.admissions.manage permission. Data only. */
return new class extends Migration
{
    public function up(): void
    {
        Permission::firstOrCreate(['name' => 'settings.admissions.manage', 'guard_name' => 'web']);
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();
        $previous = $registrar->getPermissionsTeamId();
        try {
            foreach (DB::table('schools')->pluck('id') as $id) {
                $registrar->setPermissionsTeamId($id);
                Role::where('school_id', $id)->whereIn('name', ['School administrator', 'Admissions manager'])->get()
                    ->each->givePermissionTo('settings.admissions.manage');
            }
        } finally {
            $registrar->setPermissionsTeamId($previous);
            $registrar->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Permission::where('name', 'settings.admissions.manage')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
