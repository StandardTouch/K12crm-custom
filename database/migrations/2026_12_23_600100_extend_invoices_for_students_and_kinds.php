<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** SQLite rebuilds the table for a column change; outside a transaction foreign keys can be switched off for it. */
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->unsignedBigInteger('application_id')->nullable()->change();
        });
        Schema::table('invoices', function (Blueprint $t) {
            $t->foreignId('student_id')->nullable()->constrained('students')->cascadeOnDelete();
            $t->foreignId('family_id')->nullable()->constrained('families')->cascadeOnDelete();
            $t->unsignedSmallInteger('academic_year')->nullable();
            $t->string('source_key', 80)->nullable();
            $t->unique(['school_id', 'source_key'], 'invoices_source_key_unique');
            $t->index(['school_id', 'family_id'], 'invoices_family_index');
            $t->index(['school_id', 'student_id'], 'invoices_student_index');
        });

        DB::table('invoices')->whereNotNull('application_id')->orderBy('id')->chunkById(500, function ($rows) {
            $apps = DB::table('applications')->whereIn('id', $rows->pluck('application_id'))->get(['id', 'student_id', 'family_id', 'academic_year'])->keyBy('id');
            foreach ($rows as $row) {
                if ($app = $apps->get($row->application_id)) {
                    DB::table('invoices')->where('id', $row->id)->update(['student_id' => $app->student_id, 'family_id' => $app->family_id, 'academic_year' => $app->academic_year]);
                }
            }
        });
    }

    /** application_id stays nullable: it is not safe to make it required again. */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropUnique('invoices_source_key_unique');
            $t->dropIndex('invoices_family_index');
            $t->dropIndex('invoices_student_index');
        });
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropConstrainedForeignId('student_id');
            $t->dropConstrainedForeignId('family_id');
            $t->dropColumn(['academic_year', 'source_key']);
        });
    }
};
