<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/** Data only: existing schools pick up discounts.approve and the Finance officer inbox grant. Custom roles are left alone. */
return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->grants() as $role => $names) {
            $roleIds = DB::table('roles')->where('name', $role)->pluck('id');
            foreach ($names as $name) {
                $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
                foreach ($roleIds as $roleId) {
                    DB::table('role_has_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permission->id]);
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach ($this->grants() as $role => $names) {
            DB::table('role_has_permissions')
                ->whereIn('role_id', DB::table('roles')->where('name', $role)->pluck('id'))
                ->whereIn('permission_id', DB::table('permissions')->whereIn('name', $names)->pluck('id'))
                ->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function grants(): array
    {
        return [
            'Principal' => ['discounts.approve'],
            'School administrator' => ['discounts.approve'],
            'Finance officer' => ['inbox.view', 'inbox.create'],
        ];
    }
};
