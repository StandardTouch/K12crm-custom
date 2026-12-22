<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $add = [
            'grade_id' => fn (Blueprint $t) => $t->foreignId('grade_id')->nullable()->constrained('grades')->nullOnDelete(),
            'academic_year' => fn (Blueprint $t) => $t->unsignedSmallInteger('academic_year')->nullable(),
            'frequency' => fn (Blueprint $t) => $t->string('frequency', 12)->default('annual'),
            'is_mandatory' => fn (Blueprint $t) => $t->boolean('is_mandatory')->default(true),
            'is_active' => fn (Blueprint $t) => $t->boolean('is_active')->default(true),
            'sort_order' => fn (Blueprint $t) => $t->unsignedSmallInteger('sort_order')->default(0),
        ];
        foreach ($add as $column => $definition) {
            if (! Schema::hasColumn('fee_items', $column)) {
                Schema::table('fee_items', fn (Blueprint $t) => $definition($t));
            }
        }
        Schema::table('fee_items', fn (Blueprint $t) => $t->index(['school_id', 'grade_id', 'academic_year'], 'fee_items_scope_index'));
    }

    public function down(): void
    {
        Schema::table('fee_items', function (Blueprint $t) {
            $t->dropIndex('fee_items_scope_index');
        });
        Schema::table('fee_items', function (Blueprint $t) {
            $t->dropConstrainedForeignId('grade_id');
            $t->dropColumn(['academic_year', 'frequency', 'is_mandatory', 'is_active', 'sort_order']);
        });
    }
};
