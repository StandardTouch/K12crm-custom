<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Inquiry;
use App\Models\Student;
use App\Models\Family;
use App\Models\Task;
use App\Models\User;
use App\Services\Ai;
use App\Services\Activities;
use App\Services\Automation;
use App\Services\Lookups;
use App\Services\Inquiries as InquiryService;
use App\Services\Sequences;
use Illuminate\Http\Request;
use Inertia\Inertia;

class InquiryController extends Controller
{
    public function index(Request $request)
    {
        $this->must('inquiries.view');

        $q = Inquiry::with(['campus', 'assignee'])->whereNull('merged_into_id')->latest();
        if ($s = $request->string('status')->toString()) {
            $q->where('status', $s);
        }
        if ($s = $request->string('source')->toString()) {
            $q->where('source', $s);
        }
        if ($s = $request->string('search')->toString()) {
            $q->where(fn ($w) => $w->where('parent_name', 'like', "%$s%")->orWhere('child_name', 'like', "%$s%")->orWhere('ref_no', 'like', "%$s%"));
        }
        if ($request->boolean('mine')) {
            $q->where('assignee_id', $request->user()->id);
        }

        return Inertia::render('Inquiries/Index', [
            'filters' => $request->only(['status', 'source', 'search', 'mine']),
            'inquiries' => $q->limit(200)->get()->map(fn ($i) => $this->row($i)),
            'statuses' => ['New', 'Contacted', 'Follow-up', 'Tour Booked', 'Application Started', 'Waitlisted', 'Lost', 'Enrolled'],
            'sources' => ['website', 'whatsapp', 'google', 'meta', 'referral', 'walk-in', 'open day', 'call'],
        ]);
    }

    public function create()
    {
        $this->must('inquiries.create');

        return Inertia::render('Inquiries/New', [
            'campuses' => Campus::orderBy('name')->get(['id', 'name']),
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name']),
            'sources' => ['website', 'whatsapp', 'google', 'meta', 'referral', 'walk-in', 'open day', 'call'],
        ]);
    }

    public function store(Request $request)
    {
        $this->must('inquiries.create');
        $data = $request->validate([
            'parent_name' => 'required|string|max:120',
            'child_name' => 'required|string|max:120',
            'child_dob' => 'nullable|date|before:today',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email',
            'campus_id' => 'nullable|exists:campuses,id',
            'grade_id' => 'nullable|exists:grades,id',
            'source' => 'required|string',
            'language' => 'nullable|in:en,ar',
            'message' => 'nullable|string|max:900',
        ]);
        if (empty($data['phone']) && empty($data['email'])) {
            return back()->withErrors(['phone' => 'Add a phone or an email so we can reply.'])->withInput();
        }

        $result = InquiryService::create($data, $data['source'], $request->user()->id);

        return redirect('/inquiries/'.$result['inquiry']->id)
            ->with('success', $result['duplicate'] ? 'This looks like an existing inquiry, so we linked it.' : 'Inquiry created and assigned.');
    }

    public function show(Inquiry $inquiry)
    {
        $this->must('inquiries.view');

        $siblings = Inquiry::where('family_id', $inquiry->family_id)->where('id', '!=', $inquiry->id)->get(['id', 'ref_no', 'child_name', 'status']);
        $returning = \App\Services\ReturningFamily::for($inquiry);
        $application = Application::where('student_id', Student::where('family_id', $inquiry->family_id)->value('id'))->first();

        return Inertia::render('Inquiries/Show', [
            'inquiry' => $this->row($inquiry, true),
            'timeline' => $inquiry->activities()->with('user:id,name')->limit(60)->get()->map(fn ($a) => [
                'id' => $a->id, 'type' => $a->type, 'body' => $a->body, 'outcome' => $a->outcome,
                'user' => $a->user?->name ?? 'System', 'at' => $a->created_at->diffForHumans(),
            ]),
            'tasks' => $inquiry->tasks()->orderBy('done_at')->orderBy('due_at')->get()->map(fn ($t) => [
                'id' => $t->id, 'title' => $t->title, 'due' => $t->due_at?->format('d M H:i'), 'done' => (bool) $t->done_at,
            ]),
            'siblings' => $siblings,
            'portal' => \App\Services\Guardians::portalSummary($inquiry->family),
            'canInvite' => (bool) auth('web')->user()?->can('inquiries.edit'),
            'hasEmail' => filled($inquiry->email),
            'returning' => $returning,
            'application' => $application ? ['id' => $application->id, 'ref' => $application->ref_no, 'stage' => $application->stage] : null,
            'officers' => User::role(['Admissions officer', 'Admissions manager'])->orderBy('name')->get(['id', 'name']),
            'aiNext' => Ai::nextSteps($inquiry),
            'statuses' => ['New', 'Contacted', 'Follow-up', 'Tour Booked', 'Application Started', 'Waitlisted', 'Lost', 'Enrolled'],
            'lostReasons' => Lookups::options('lost_reason'),
            'campuses' => Campus::orderBy('name')->get(['id', 'name']),
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name']),
        ]);
    }

    public function activity(Request $request, Inquiry $inquiry)
    {
        $this->must('inquiries.edit');
        $data = $request->validate([
            'type' => 'required|in:call,note,email,whatsapp,visit',
            'body' => 'required|string|max:900',
            'outcome' => 'nullable|string|max:60',
        ]);
        Activities::log($inquiry, $data['type'], $data['body'], $request->user()->id, $data['outcome'] ?? null);
        if (!$inquiry->first_response_at) {
            $inquiry->update(['first_response_at' => now(), 'status' => $inquiry->status === 'New' ? 'Contacted' : $inquiry->status]);
        }

        return $this->ok('Logged.');
    }

    public function task(Request $request, Inquiry $inquiry)
    {
        $this->must('inquiries.edit');
        $data = $request->validate(['title' => 'required|string|max:160', 'due_at' => 'nullable|date']);
        Task::create([
            'subject_type' => $inquiry->getMorphClass(), 'subject_id' => $inquiry->id,
            'assignee_id' => $inquiry->assignee_id ?? $request->user()->id,
            'title' => $data['title'], 'due_at' => $data['due_at'] ?? now()->addDay(),
        ]);

        return $this->ok('Task added.');
    }

    public function completeTask(Task $task)
    {
        $this->must('inquiries.edit');
        $task->update(['done_at' => now()]);

        return $this->ok('Task done.');
    }

    public function status(Request $request, Inquiry $inquiry)
    {
        $this->must('inquiries.edit');
        $data = $request->validate([
            'status' => 'required|string',
            'lost_reason' => 'nullable|string|max:60',
            'lost_note' => 'nullable|string|max:255',
        ]);
        $lost = $data['status'] === 'Lost';
        // A lead closed as Lost must say why, from the school's list. "Other" needs a note.
        if ($lost) {
            $request->validate(['lost_reason' => 'required']);
            abort_unless(Lookups::allows('lost_reason', $data['lost_reason']), 422, 'Choose a reason from the list.');
            if ($data['lost_reason'] === 'other') {
                $request->validate(['lost_note' => 'required|string|max:255']);
            }
        }
        $from = $inquiry->status;
        $reason = $lost ? $data['lost_reason'] : null;
        $note = $lost && $reason === 'other' ? $data['lost_note'] : null;
        $inquiry->update(['status' => $data['status'], 'lost_reason' => $reason, 'lost_note' => $note]);
        $label = $reason ? collect(Lookups::options('lost_reason'))->firstWhere('key', $reason)['label_en'] ?? $reason : null;
        Activities::log($inquiry, 'system', "Status changed from {$from} to {$data['status']}".($label ? ': '.$label.($note ? ' ('.$note.')' : '') : ''));

        return $this->ok('Status updated.');
    }

    public function assign(Request $request, Inquiry $inquiry)
    {
        $this->must('inquiries.assign');
        $data = $request->validate(['assignee_id' => 'nullable|exists:users,id']);
        $inquiry->update(['assignee_id' => $data['assignee_id'] ?? null]);
        Activities::log($inquiry, 'system', 'Reassigned to '.(User::find($data['assignee_id'] ?? 0)?->name ?? 'nobody'));

        return $this->ok('Assigned.');
    }

    /** Turns an inquiry into a student and an application in the Application Started stage. */
    public function convert(Request $request, Inquiry $inquiry)
    {
        $this->must('applications.create');
        $data = $request->validate(['grade_id' => 'required|exists:grades,id', 'campus_id' => 'required|exists:campuses,id']);

        $family = $inquiry->family ?? Family::create(['name' => $inquiry->parent_name, 'primary_phone' => $inquiry->phone, 'primary_email' => $inquiry->email,
            'preferred_language' => $inquiry->language ?: 'en', 'is_demo' => (bool) $inquiry->is_demo,
        ]);
        $student = Student::create([
            'family_id' => $family->id,
            'first_name' => explode(' ', $inquiry->child_name)[0],
            'last_name' => trim(str_replace(explode(' ', $inquiry->child_name)[0], '', $inquiry->child_name)) ?: '-',
            'date_of_birth' => $inquiry->child_dob,
        ]);
        $app = Application::create([
            'ref_no' => Sequences::next('APP'),
            'student_id' => $student->id,
            'family_id' => $family->id,
            'inquiry_id' => $inquiry->id,
            'campus_id' => $data['campus_id'],
            'grade_id' => $data['grade_id'],
            'assignee_id' => $inquiry->assignee_id,
            'academic_year' => (int) now()->format('Y') + 1,
            'stage' => 'Application Started',
        ]);
        $inquiry->update(['status' => 'Application Started', 'family_id' => $family->id]);
        Activities::log($inquiry, 'system', 'Application '.$app->ref_no.' started.');
        Automation::fire('application.created', $app);
        if ($g = \App\Services\Guardians::ensureForApplication($app)) {
            \App\Services\Guardians::invite($g, 'start', auth()->id());
        }

        return redirect('/applications/'.$app->id)->with('success', 'Application started.');
    }

    private function row(Inquiry $i, bool $full = false): array
    {
        $base = [
            'id' => $i->id, 'ref' => $i->ref_no, 'parent' => $i->parent_name, 'child' => $i->child_name,
            'phone' => $i->phone, 'email' => $i->email, 'source' => $i->source, 'status' => $i->status,
            'score' => $i->score, 'campus' => $i->campus?->name, 'assignee' => $i->assignee?->name,
            'assignee_id' => $i->assignee_id, 'created' => $i->created_at->format('d M Y'), 'dob' => $i->child_dob?->format('Y-m-d'),
            'message' => $i->message, 'language' => $i->language, 'campus_id' => $i->campus_id, 'grade_id' => $i->grade_id,
            'overdue' => $i->overdue_level,
        ];

        return $base;
    }
}
