<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admission_stages', function (Blueprint $table) {
            $table->boolean('notify_parent')->default(false)->after('active');
        });

        DB::table('admission_stages')->whereIn('key', [
            'Application Submitted', 'Documents Pending', 'Assessment Scheduled', 'Waitlisted',
            'Payment Pending', 'Registration Pending', 'Enrolled',
        ])->update(['notify_parent' => true]);
    }

    public function down(): void
    {
        Schema::table('admission_stages', function (Blueprint $table) {
            $table->dropColumn('notify_parent');
        });
    }
};
