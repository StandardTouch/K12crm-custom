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
use App\Rules\PhoneNumber;
use App\Services\Ai;
use App\Services\Assignment;
use App\Services\Activities;
use App\Services\Automation;
use App\Services\Lookups;
use App\Services\Inquiries as InquiryService;
use App\Services\Sequences;
use App\Services\Curricula;
use App\Support\Countries;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Rules\SchoolExists;
use App\Rules\SchoolStaff;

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
            'inquiries' => $q->paginate(50)->withQueryString()->through(fn ($i) => $this->row($i)),
            'statuses' => Inquiry::STATUSES,
            'statusLabels' => Inquiry::statusLabels(),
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
            'phoneCountries' => Countries::phoneOptions(),
            'gradeRanges' => Curricula::gradeDobRanges((int) now()->addYear()->format('Y')),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('inquiries.create');
        // Older payloads send one child at the top level.
        if (! $request->has('children')) {
            $request->merge(['children' => [$request->only(['child_name', 'child_dob', 'child_gender', 'grade_id'])]]);
        }
        $phoneCountry = $request->input('phone_country') === 'intl' ? null : ($request->input('phone_country') ?: Tenant::school()->country);
        $data = $request->validate([
            'parent_name' => 'required|string|max:120',
            'phone' => ['nullable', 'string', 'max:30', new PhoneNumber($phoneCountry)],
            'phone_country' => ['nullable', Rule::in([...Countries::codes(), 'intl'])],
            'email' => 'nullable|email',
            'campus_id' => ['nullable', 'integer', new SchoolExists('campuses')],
            'grade_id' => ['nullable', 'integer', new SchoolExists('grades')],
            'source' => 'required|string',
            'language' => 'nullable|in:en,ar',
            'message' => 'nullable|string|max:900',
            'children' => 'required|array|min:1|max:6',
            'children.*.child_name' => 'required|string|max:120',
            'children.*.child_dob' => 'nullable|date|before:today',
            'children.*.child_gender' => 'nullable|in:male,female',
            'children.*.grade_id' => ['nullable', Rule::exists('grades', 'id')->where('school_id', Tenant::id())],
        ]);
        if (empty($data['phone']) && empty($data['email'])) {
            return back()->withErrors(['phone' => __('inquiries.phoneOrEmail')])->withInput();
        }
        if (filled($data['phone'] ?? null)) {
            $data['phone'] = Phone::normalise($data['phone'], $phoneCountry);
        }

        $base = Arr::except($data, ['children', 'phone_country']);
        $familyId = null;
        $created = [];
        foreach ($data['children'] as $child) {
            $result = InquiryService::create(array_merge($base, $child), $data['source'], $request->user()->id, $familyId ? ['family_id' => $familyId] : []);
            $familyId ??= $result['inquiry']->family_id;
            $created[] = $result;
        }

        $inq = $created[0]['inquiry']->fresh('assignee');
        if (count($created) > 1) {
            $msg = __('inquiries.created_many', ['count' => count($created)]);
        } else {
            $msg = $created[0]['duplicate']
                ? __('inquiries.linkedExisting')
                : ($inq->assignee_id ? __('inquiries.createdAssigned', ['name' => $inq->assignee?->name]) : __('inquiries.createdUnassigned'));
        }

        return redirect('/inquiries/'.$inq->id)
            ->with('success', $msg);
    }

    public function show(Inquiry $inquiry)
    {
        $this->must('inquiries.view');

        $siblings = Inquiry::where('family_id', $inquiry->family_id)->where('id', '!=', $inquiry->id)->get(['id', 'ref_no', 'child_name', 'status']);
        $returning = \App\Services\ReturningFamily::for($inquiry);
        $application = Application::where('inquiry_id', $inquiry->id)->latest('id')->first();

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
            'officers' => Assignment::officerQuery(Tenant::id())->orderBy('users.name')->get(['users.id', 'users.name']),
            'aiNext' => Ai::nextSteps($inquiry),
            'statuses' => Inquiry::STATUSES,
            'statusLabels' => Inquiry::statusLabels(),
            'appointments' => \App\Models\Appointment::where('subject_type', $inquiry->getMorphClass())->where('subject_id', $inquiry->id)->orderBy('starts_at')->get()->map(fn ($a) => [
                'id' => $a->id, 'title' => $a->title, 'type' => $a->type, 'starts_at' => $a->starts_at->format('d M Y H:i'),
                'status' => $a->status, 'mine' => $a->assignee_id === auth()->id(),
            ]),
            'canBook' => (bool) auth('web')->user()?->can('calendar.create'),
            'histories' => $inquiry->statusHistories()->with('user:id,name')->limit(30)->get()->map(fn ($h) => [
                'from' => $h->from_status, 'to' => $h->to_status, 'reason' => $h->reason,
                'user' => $h->user?->name, 'at' => $h->created_at->format('d M Y H:i'),
            ]),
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
            $inquiry->update(['first_response_at' => now()]);
            if ($inquiry->status === 'New') {
                InquiryService::changeStatus($inquiry, 'Contacted', $request->user()->id);
            }
        }

        return $this->ok(__('ui.inquiry.logged'));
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

        return $this->ok(__('ui.inquiry.task_added'));
    }

    public function completeTask(Task $task)
    {
        $this->must('inquiries.edit');
        $task->update(['done_at' => now()]);

        return $this->ok(__('ui.inquiry.task_done'));
    }

    public function status(Request $request, Inquiry $inquiry)
    {
        $this->must('inquiries.edit');
        $data = $request->validate([
            'status' => ['required', Rule::in(Inquiry::STATUSES)],
            'lost_reason' => 'nullable|string|max:60',
            'lost_note' => 'nullable|string|max:255',
        ]);
        InquiryService::changeStatus($inquiry, $data['status'], $request->user()->id, $data['lost_reason'] ?? null, $data['lost_note'] ?? null);

        return $this->ok(__('ui.inquiry.status_updated'));
    }

    public function assign(Request $request, Inquiry $inquiry)
    {
        $this->must('inquiries.assign');
        $data = $request->validate(['assignee_id' => ['nullable', 'integer', new SchoolStaff]]);
        $old = (int) $inquiry->assignee_id;
        $inquiry->update(['assignee_id' => $data['assignee_id'] ?? null]);
        if ((int) $inquiry->assignee_id !== $old) {
            \App\Services\CrmNotify::leadAssigned($inquiry, auth()->id());
        }
        Activities::log($inquiry, 'system', 'Reassigned to '.(User::find($data['assignee_id'] ?? 0)?->name ?? 'nobody'), $request->user()->id);

        return $this->ok(__('ui.inquiry.assigned'));
    }

    /** Turns an inquiry into a student and an application in the Application Started stage. */
    public function convert(Request $request, Inquiry $inquiry)
    {
        $this->must('applications.create');
        $data = $request->validate([
            'grade_id' => ['required', 'integer', Rule::exists('grades', 'id')->where('school_id', Tenant::id())],
            'campus_id' => ['required', 'integer', Rule::exists('campuses', 'id')->where('school_id', Tenant::id())],
            'academic_year' => 'nullable|integer|between:'.now()->year.','.(now()->year + 2),
        ]);

        // Converting twice must not create a second student or application. The lock makes a double submit wait.
        [$app, $created] = DB::transaction(function () use ($inquiry, $data, $request) {
            $locked = Inquiry::whereKey($inquiry->id)->lockForUpdate()->firstOrFail();
            if ($existing = Application::where('inquiry_id', $locked->id)->first()) {
                return [$existing, false];
            }

            $family = $locked->family ?? Family::create(['name' => $locked->parent_name, 'primary_phone' => $locked->phone, 'primary_email' => $locked->email,
                'preferred_language' => $locked->language ?: 'en', 'is_demo' => (bool) $locked->is_demo,
            ]);
            $name = trim(preg_replace('/\s+/u', ' ', (string) $locked->child_name));
            $first = explode(' ', $name)[0];
            $last = trim(mb_substr($name, mb_strlen($first)));
            $student = Student::create([
                'family_id' => $family->id,
                'first_name' => $first,
                'last_name' => $last !== '' ? $last : '-',
                'date_of_birth' => $locked->child_dob,
            ]);
            $app = Application::create([
                'ref_no' => Sequences::next('APP'),
                'student_id' => $student->id,
                'family_id' => $family->id,
                'inquiry_id' => $locked->id,
                'campus_id' => $data['campus_id'],
                'grade_id' => $data['grade_id'],
                'assignee_id' => $locked->assignee_id,
                'academic_year' => $data['academic_year'] ?? ((int) now()->format('Y') + 1),
                'stage' => 'Application Started',
                'form_id' => \App\Models\ApplicationForm::where('audience', 'parent')->where('status', 'published')->latest('version')->value('id'),
                // Keys match the standard parent form, so the family does not type them again.
                'answers' => array_filter([
                    'student_first_name' => $first, 'student_last_name' => $last !== '' ? $last : null,
                    'date_of_birth' => $locked->child_dob?->format('Y-m-d'),
                ]),
            ]);
            $locked->update(['family_id' => $family->id]);
            InquiryService::changeStatus($locked, 'Application Started', $request->user()->id, null, null, false);
            Activities::log($locked, 'system', 'Application '.$app->ref_no.' started.', $request->user()->id);

            return [$app, true];
        });

        if (!$created) {
            return redirect('/applications/'.$app->id)->with('success', __('admissions.convert.already_converted'));
        }

        Automation::fire('application.created', $app);
        if ($g = \App\Services\Guardians::ensureForApplication($app)) {
            \App\Services\Guardians::invite($g, 'start', auth()->id());
        }

        return redirect('/applications/'.$app->id)->with('success', __('ui.inquiry.application_started'));
    }

    private function row(Inquiry $i, bool $full = false): array
    {
        $base = [
            'id' => $i->id, 'ref' => $i->ref_no, 'parent' => $i->parent_name, 'child' => $i->child_name,
            'phone' => $i->phone, 'email' => $i->email, 'source' => $i->source, 'status' => $i->status,
            'score' => $i->score, 'campus' => $i->campus?->name, 'assignee' => $i->assignee?->name,
            'assignee_id' => $i->assignee_id, 'created' => $i->created_at->format('d M Y'), 'dob' => $i->child_dob?->format('Y-m-d'),
            'message' => $i->message, 'language' => $i->language, 'campus_id' => $i->campus_id, 'grade_id' => $i->grade_id,
            'overdue' => $i->overdue_level, 'gender' => $i->child_gender,
        ];

        return $base;
    }
}
