<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\AbsenceRequest;
use App\Services\Sis\AbsenceRequests;
use App\Services\Sis\Sis;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The staff queue of guardian absence requests: approve or reject, with a note. */
class AbsenceRequestController extends Controller
{
    public function index(Request $request)
    {
        $this->must('sis_attendance.view');
        Sis::assertEnabled();
        $status = in_array($request->query('status'), AbsenceRequest::STATUSES, true) ? $request->query('status') : 'pending';

        $rows = AbsenceRequest::with(['student:id,first_name,last_name,student_no', 'guardian:id,name'])
            ->where('status', $status)->orderByDesc('id')->limit(100)->get();

        return Inertia::render('Sis/Attendance/Requests', [
            'status' => $status,
            'counts' => collect(AbsenceRequest::STATUSES)->mapWithKeys(fn ($s) => [$s => AbsenceRequest::where('status', $s)->count()]),
            'requests' => $rows->map(fn (AbsenceRequest $r) => [
                'id' => $r->id,
                'student' => $r->student?->fullName(),
                'studentNo' => $r->student?->student_no,
                'guardian' => $r->guardian?->name,
                'from' => $r->date_from->toDateString(),
                'to' => $r->date_to->toDateString(),
                'sessions' => $r->sessions,
                'reason' => $r->reason,
                'note' => $r->note,
                'hasAttachment' => (bool) $r->attachment_path,
                'status' => $r->status,
                'decisionNote' => $r->decision_note,
            ])->values(),
            'canDecide' => (bool) $request->user('web')?->can('sis_attendance.amend'),
        ]);
    }

    public function decide(Request $request)
    {
        $this->must('sis_attendance.amend');
        $absence = AbsenceRequest::findOrFail($request->route('absenceRequest'));
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'decision_note' => ['nullable', 'string', 'max:255'],
        ]);

        AbsenceRequests::decide($absence, $data['decision'], $data['decision_note'] ?? null, $request->user('web'));

        return back()->with('success', __('sis_attendance.request_decided'));
    }
}
