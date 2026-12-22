<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::table('deposits', function (Blueprint $t) {
            $t->unsignedBigInteger('application_id')->nullable()->change();
        });
        Schema::table('deposits', function (Blueprint $t) {
            $t->foreignId('student_id')->nullable()->constrained('students')->cascadeOnDelete();
            $t->unsignedSmallInteger('academic_year')->nullable();
        });
        DB::table('deposits')->whereNotNull('application_id')->orderBy('id')->chunkById(500, function ($rows) {
            $apps = DB::table('applications')->whereIn('id', $rows->pluck('application_id'))->get(['id', 'student_id', 'academic_year'])->keyBy('id');
            foreach ($rows as $row) {
                if ($app = $apps->get($row->application_id)) {
                    DB::table('deposits')->where('id', $row->id)->update(['student_id' => $app->student_id, 'academic_year' => $app->academic_year]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('deposits', function (Blueprint $t) {
            $t->dropConstrainedForeignId('student_id');
            $t->dropColumn('academic_year');
        });
    }
};
