<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\AbsenceRequest;
use App\Models\Student;
use App\Services\Sis\AbsenceRequests;
use App\Services\Sis\Sis;
use App\Services\Sis\SisPolicy;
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

        $user = $request->user('web');
        // Without school-wide rights, only requests for the user's own students are listed.
        $limit = ! $user->can('sis_attendance.view_all') && ! $user->can('sis_attendance.amend');
        $base = fn () => AbsenceRequest::query()
            ->when($limit, fn ($q) => $q->whereIn('student_id', SisPolicy::scopeStudents(Student::query(), $user)->select('students.id')));

        $rows = $base()->with(['student:id,first_name,last_name,student_no', 'guardian:id,name'])
            ->where('status', $status)->orderByDesc('id')->limit(100)->get();

        return Inertia::render('Sis/Attendance/Requests', [
            'status' => $status,
            'counts' => collect(AbsenceRequest::STATUSES)->mapWithKeys(fn ($s) => [$s => $base()->where('status', $s)->count()]),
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
            'canDecide' => $user->can('sis_attendance.amend') || $user->can('sis_attendance.amend_own'),
        ]);
    }

    public function decide(Request $request)
    {
        $this->mustAny(['sis_attendance.amend', 'sis_attendance.amend_own']);
        $absence = AbsenceRequest::findOrFail($request->route('absenceRequest'));
        $user = $request->user('web');
        if (! $user->can('sis_attendance.amend') && ! SisPolicy::canSeeStudent($user, $absence->student)) {
            abort(404);
        }
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'decision_note' => ['nullable', 'string', 'max:255'],
        ]);

        AbsenceRequests::decide($absence, $data['decision'], $data['decision_note'] ?? null, $request->user('web'));

        return back()->with('success', __('sis_attendance.request_decided'));
    }
}
