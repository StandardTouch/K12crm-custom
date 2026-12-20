<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\AttendanceMark;
use App\Services\Sis\AttendanceStats;
use App\Services\Sis\Sis;
use App\Services\Sis\SisAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

/** Unexplained absences: absent marks with no reason and no approved request, until someone follows up. */
class AttendanceFollowUpController extends Controller
{
    public function index(Request $request)
    {
        $this->must('sis_attendance.view_all');
        Sis::assertEnabled();
        $from = Carbon::parse((string) $request->query('from', Carbon::today()->subDays(14)->toDateString()))->startOfDay();
        $to = Carbon::parse((string) $request->query('to', Carbon::today()->toDateString()))->endOfDay();

        $rows = AttendanceStats::unexplained($from, $to);

        return Inertia::render('Sis/Attendance/FollowUps', [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'rows' => $rows->map(fn (AttendanceMark $m) => [
                'id' => $m->id,
                'date' => $m->register->date->toDateString(),
                'student' => $m->student?->fullName(),
                'studentNo' => $m->student?->student_no,
                'section' => $m->register->section?->name ?? $m->register->classGroup?->name,
                'code' => $m->code?->code,
            ])->values(),
        ]);
    }

    public function followUp(Request $request)
    {
        $this->must('sis_attendance.view_all');
        $mark = AttendanceMark::with('register')->findOrFail($request->route('mark'));
        $data = $request->validate(['note' => ['required', 'string', 'max:255']]);

        $mark->forceFill([
            'followed_up_at' => now(), 'followed_up_by' => $request->user('web')->id, 'follow_up_note' => $data['note'],
        ])->save();
        SisAudit::record('attendance.follow_up', $mark, null, ['note' => $data['note']], 'ui');

        return back()->with('success', __('sis_attendance.follow_up_saved'));
    }
}
