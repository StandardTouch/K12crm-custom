<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Data only. Brings existing seat reservations and waitlist entries in line with the
 * one-active-reservation and one-waitlist-place rules, and counts pipeline enrolments
 * for grades with no sections.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Reservations of applications already enrolled are used up, not active.
        DB::table('seat_reservations')
            ->where('status', 'Active')
            ->whereIn('application_id', DB::table('applications')->select('id')->where('stage', 'Enrolled'))
            ->update(['status' => 'Converted']);

        // 2. One active reservation per application: keep the newest, release the rest.
        $multiReservation = DB::table('seat_reservations')
            ->select('application_id')
            ->where('status', 'Active')
            ->groupBy('application_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('application_id');
        foreach ($multiReservation as $applicationId) {
            $keep = DB::table('seat_reservations')->where('application_id', $applicationId)->where('status', 'Active')->max('id');
            DB::table('seat_reservations')
                ->where('application_id', $applicationId)
                ->where('status', 'Active')
                ->where('id', '!=', $keep)
                ->update(['status' => 'Released']);
        }

        // 3. One waitlist place per application: keep the lowest position (then lowest id), remove the rest.
        $multiWaitlist = DB::table('waitlist_entries')
            ->select('application_id')
            ->whereIn('status', ['Waiting', 'Offered'])
            ->groupBy('application_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('application_id');
        foreach ($multiWaitlist as $applicationId) {
            $keep = DB::table('waitlist_entries')
                ->where('application_id', $applicationId)
                ->whereIn('status', ['Waiting', 'Offered'])
                ->orderBy('position')
                ->orderBy('id')
                ->value('id');
            DB::table('waitlist_entries')
                ->where('application_id', $applicationId)
                ->whereIn('status', ['Waiting', 'Offered'])
                ->where('id', '!=', $keep)
                ->update(['status' => 'Removed']);
        }

        // 4. Pipeline enrolments in grades with no sections count against seat_capacities.enrolled.
        $rows = DB::table('applications')
            ->select('school_id', 'campus_id', 'grade_id', 'academic_year', DB::raw('COUNT(*) as n'))
            ->where('stage', 'Enrolled')
            ->whereNull('section_id')
            ->groupBy('school_id', 'campus_id', 'grade_id', 'academic_year')
            ->get();
        foreach ($rows as $row) {
            $hasSections = DB::table('sections')
                ->where('school_id', $row->school_id)
                ->where('campus_id', $row->campus_id)
                ->where('grade_id', $row->grade_id)
                ->where('academic_year', $row->academic_year)
                ->exists();
            if ($hasSections) {
                continue;
            }
            DB::table('seat_capacities')
                ->where('school_id', $row->school_id)
                ->where('campus_id', $row->campus_id)
                ->where('grade_id', $row->grade_id)
                ->where('academic_year', $row->academic_year)
                ->increment('enrolled', (int) $row->n);
        }
    }

    public function down(): void
    {
        // Data-only migration: nothing to reverse.
    }
};
