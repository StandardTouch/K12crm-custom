<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Application;
use App\Models\Campus;
use App\Models\User;
use App\Services\Activities;
use App\Services\CalendarSync;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Rules\SchoolExists;
use App\Rules\SchoolStaff;

class CalendarController extends Controller
{
    public function index()
    {
        $this->must('calendar.view');

        return Inertia::render('Calendar/Index', [
            'events' => Appointment::with(['campus', 'assignee'])->orderBy('starts_at')->get()->map(fn ($a) => [
                'id' => $a->id,
                'title' => $a->title,
                'type' => $a->type,
                'start' => $a->starts_at->toIso8601String(),
                'end' => $a->ends_at->toIso8601String(),
                'status' => $a->status,
                'campus' => $a->campus->name,
                'assignee' => $a->assignee?->name,
            ]),
            'campuses' => Campus::orderBy('name')->get(['id', 'name']),
            'officers' => User::role(['Admissions officer', 'Admissions manager', 'Academic reviewer'])->orderBy('name')->get(['id', 'name']),
            'applications' => Application::with('student')->get()->map(fn ($a) => ['id' => $a->id, 'label' => $a->ref_no.' · '.$a->student->fullName()]),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('calendar.create');
        $data = $request->validate([
            'type' => 'required|in:tour,interview,assessment,open_day',
            'campus_id' => ['required', 'integer', new SchoolExists('campuses')],
            'starts_at' => 'required|date',
            'duration_minutes' => 'required|integer|min:15|max:240',
            'application_id' => ['nullable', 'integer', new SchoolExists('applications')],
            'assignee_id' => ['nullable', 'integer', new SchoolStaff],
            'title' => 'nullable|string|max:120',
        ]);

        $start = \Carbon\Carbon::parse($data['starts_at']);
        $conflict = Appointment::where('campus_id', $data['campus_id'])
            ->where('starts_at', '<', $start->copy()->addMinutes($data['duration_minutes']))
            ->where('ends_at', '>', $start)->where('status', 'Booked')
            ->when($data['assignee_id'] ?? null, fn ($q, $id) => $q->where('assignee_id', $id))
            ->exists();
        if ($conflict) {
            return back()->withErrors(['starts_at' => 'That slot clashes with another booking. Pick another time.'])->withInput();
        }
        $assigneeId = $data['assignee_id'] ?? $request->user()->id;
        if (CalendarSync::busy($assigneeId, $start, $start->copy()->addMinutes($data['duration_minutes']))) {
            return back()->withErrors(['starts_at' => 'That person is busy in their own calendar at this time.'])->withInput();
        }

        $app = !empty($data['application_id']) ? Application::find($data['application_id']) : null;
        $appt = Appointment::create([
            'type' => $data['type'],
            'campus_id' => $data['campus_id'],
            'subject_type' => $app?->getMorphClass(),
            'subject_id' => $app?->id,
            'title' => ($data['title'] ?? null) ?: ucfirst(str_replace('_', ' ', $data['type'])).($app ? ' · '.$app->student->fullName() : ''),
            'starts_at' => $start,
            'ends_at' => $start->copy()->addMinutes($data['duration_minutes']),
            'assignee_id' => $data['assignee_id'] ?? $request->user()->id,
        ]);
        if ($app) {
            Activities::log($app, 'system', 'Booked: '.$appt->title.' on '.$start->format('d M H:i'));
        }

        return $this->ok('Booked.');
    }

    public function status(Request $request, Appointment $appointment)
    {
        $this->must('calendar.edit');
        $data = $request->validate(['status' => 'required|in:Booked,Attended,Cancelled,No-show']);
        $appointment->update(['status' => $data['status']]);

        return $this->ok('Marked as '.$data['status'].'.');
    }

    /** Drag or resize on the calendar. The same clash check as booking applies. */
    public function reschedule(Request $request, Appointment $appointment)
    {
        $this->must('calendar.edit');
        $data = $request->validate([
            'starts_at' => 'required|date',
            'ends_at' => 'required|date|after:starts_at',
        ]);

        $start = \Carbon\Carbon::parse($data['starts_at']);
        $end = \Carbon\Carbon::parse($data['ends_at']);
        $clash = Appointment::where('id', '!=', $appointment->id)
            ->where('campus_id', $appointment->campus_id)
            ->where('status', 'Booked')
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->when($appointment->assignee_id, fn ($q, $id) => $q->where('assignee_id', $id))
            ->exists();
        if ($clash || CalendarSync::busy($appointment->assignee_id, $start, $end)) {
            return response()->json(['message' => __('calendar.clash')], 422);
        }

        $appointment->update(['starts_at' => $start, 'ends_at' => $end]);

        return response()->json(['ok' => true]);
    }
}
