<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Platform-level table: who administers an education group. No school_id on purpose. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('education_group_admins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('education_group_id')->constrained('education_groups')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['education_group_id', 'user_id']);
        });

        $rows = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->join('schools', 'schools.id', '=', 'roles.school_id')
            ->where('roles.name', 'Group administrator')
            ->where('model_has_roles.model_type', User::class)
            ->select('schools.education_group_id', 'model_has_roles.model_id as user_id')
            ->distinct()->get();

        foreach ($rows as $row) {
            DB::table('education_group_admins')->insertOrIgnore([
                'education_group_id' => $row->education_group_id, 'user_id' => $row->user_id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('education_group_admins');
    }
};
