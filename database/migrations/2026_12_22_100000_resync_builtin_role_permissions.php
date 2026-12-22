<?php

use Illuminate\Database\Migrations\Migration;

/** Data only. Re-syncs the built-in role permissions of every school from Access::ROLES. */
return new class extends Migration
{
    public function up(): void
    {
        \App\Models\School::query()->orderBy('id')->get()->each(fn ($s) => \App\Services\BuiltInRoles::sync($s));
    }

    public function down(): void
    {
    }
};
