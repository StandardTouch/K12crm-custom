<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Services\Ics;
use Illuminate\Http\Response;

/** The calendar file for a reminder. The link is signed and expires after 7 days; no login needed. */
class AppointmentCalendarController extends Controller
{
    public function show(string $school, Appointment $appointment): Response
    {
        $ics = Ics::event('appt-'.$appointment->id, $appointment->title, $appointment->starts_at, $appointment->ends_at, 'Reply to the school to reschedule.');

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="appointment-'.$appointment->id.'.ics"',
        ]);
    }
}
