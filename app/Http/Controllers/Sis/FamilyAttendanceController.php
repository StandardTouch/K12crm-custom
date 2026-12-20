<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\AbsenceRequest;
use App\Models\Student;
use App\Services\Sis\AbsenceRequests;
use App\Services\Sis\SisRuleException;
use App\Support\Tenant;
use Illuminate\Http\Request;

/** Parent side of attendance: ask the school that a child is away. */
class FamilyAttendanceController extends Controller
{
    public function store(Request $request)
    {
        $guardian = $request->user('parent');
        $student = Student::findOrFail($request->route('student'));
        $data = $request->validate([
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'sessions' => ['nullable', 'in:'.implode(',', AbsenceRequest::SESSIONS)],
            'reason' => ['required', 'in:'.implode(',', AbsenceRequest::REASONS)],
            'note' => ['nullable', 'string', 'max:500'],
            'attachment' => ['nullable', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ]);

        if ($request->hasFile('attachment')) {
            $data['attachment_path'] = $request->file('attachment')->store('sis/absence/'.Tenant::id(), 'local');
        }

        try {
            AbsenceRequests::request($guardian, $student, $data);
        } catch (SisRuleException $e) {
            return back()->withErrors(['date_from' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_attendance.parent_request_sent'));
    }
}
