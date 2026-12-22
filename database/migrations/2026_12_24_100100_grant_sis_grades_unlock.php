<?php

use App\Models\School;
use App\Services\Sis\Sis;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

/** Data only. Gives SIS schools the new sis_grades.unlock permission on the built-in roles that hold it. */
return new class extends Migration
{
    public function up(): void
    {
        Permission::firstOrCreate(['name' => 'sis_grades.unlock', 'guard_name' => 'web']);
        School::query()->where('sis_enabled', true)->orderBy('id')->get()->each(fn (School $school) => Sis::ensureRoles($school));
    }

    public function down(): void
    {
        // No-op: the permission is additive.
    }
};
