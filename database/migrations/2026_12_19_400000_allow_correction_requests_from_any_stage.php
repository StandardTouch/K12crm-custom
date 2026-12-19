<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Staff can ask for corrections at any stage from Application Submitted to Registration Pending.
 * The stage the application was in is saved on the request, so the family's resubmission
 * returns it there. Existing schools get the new moves here; new schools get them in AdmissionStages::ensure.
 */
return new class extends Migration
{
    private const FROM = [
        'Application Submitted', 'Documents Pending', 'Assessment Scheduled', 'Under Review',
        'Admission Approved', 'Offer Sent', 'Offer Accepted', 'Payment Pending', 'Registration Pending',
    ];

    public function up(): void
    {
        Schema::table('correction_requests', function (Blueprint $t) {
            $t->string('stage_before', 60)->nullable()->after('status');
        });

        foreach (DB::table('schools')->pluck('id') as $schoolId) {
            foreach (self::FROM as $from) {
                DB::table('stage_transitions')->insertOrIgnore([
                    ['school_id' => $schoolId, 'from_key' => $from, 'to_key' => 'Correction requested'],
                    ['school_id' => $schoolId, 'from_key' => 'Correction requested', 'to_key' => $from],
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('correction_requests', function (Blueprint $t) {
            $t->dropColumn('stage_before');
        });
    }
};
