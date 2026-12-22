<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Support\Countries;
use App\Models\Appointment;
use App\Models\SeatReservation;
use App\Models\Sis\Handoff;
use App\Notifications\OfferAwaitingApproval;
use App\Notifications\ReviewerAssigned;
use App\Services\AdmissionsFlow;
use App\Services\ApplicationForms;
use App\Services\NextAction;
use App\Services\RegistrationChecklist;
use App\Services\Sections;
use App\Services\Sis\Sis;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use App\Models\Inquiry;
use App\Services\AdmissionStages;
use App\Models\Campus;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Grade;
use App\Models\Offer;
use App\Models\Review;
use App\Models\User;
use App\Services\Activities;
use App\Services\Ai;
use App\Services\Assignment;
use App\Services\Automation;
use App\Services\CrmNotify;
use App\Services\MessageTemplates;
use App\Services\Messaging;
use App\Services\Pipeline;
use App\Services\Seats;
use App\Services\Finance;
use App\Services\Offers;
use App\Models\OfferStatusHistory;
use Illuminate\Support\Facades\DB;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Rules\SchoolStaff;

class PipelineController extends Controller
{
    /** Checklist keys and the English names they were saved under before country packs. */
    /** Kanban board, one column per stage. */
    public function board(Request $request)
    {
        $this->must('applications.view');

        $apps = Application::with(['student', 'campus', 'grade', 'assignee'])->get();

        // Inquiries that have no application yet show in the column for their status, so they are not lost.
        $converted = Application::whereNotNull('inquiry_id')->pluck('inquiry_id');
        $newInquiries = Inquiry::with(['campus', 'grade', 'assignee'])
            ->whereIn('status', array_keys(Inquiry::STATUS_STAGE))
            ->whereNotIn('id', $converted)
            ->latest()
            ->limit(200)
            ->get();

        $columns = collect(AdmissionStages::columnKeys())->map(function ($stage) use ($apps, $newInquiries) {
            $cards = $apps->where('stage', $stage)->values()->map(fn ($a) => $this->card($a));
            $inquiryCards = $newInquiries
                ->filter(fn ($i) => (Inquiry::STATUS_STAGE[$i->status] ?? null) === $stage)
                ->map(fn ($i) => $this->inquiryCard($i));

            return ['stage' => $stage, 'cards' => $cards->concat($inquiryCards)->values()];
        })->values();

        $endKeys = AdmissionStages::endKeys();
        $ended = $apps->whereIn('stage', $endKeys)->values()->map(fn ($a) => $this->card($a))
            ->concat($newInquiries->filter(fn ($i) => in_array(Inquiry::STATUS_STAGE[$i->status] ?? null, $endKeys, true))
                ->map(fn ($i) => $this->inquiryCard($i)))
            ->values();

        return Inertia::render('Admissions/Pipeline', [
            'columns' => $columns,
            'inquiryTotal' => Inquiry::whereIn('status', array_keys(Inquiry::STATUS_STAGE))->whereNotIn('id', $converted)->count(),
            'ended' => $ended,
            'canApprove' => (bool) $request->user()?->can('applications.approve'),
            'stages' => AdmissionStages::columnKeys(),
            'stageLabels' => AdmissionStages::labels(),
        ]);
    }

    public function index(Request $request)
    {
        $this->must('applications.view');

        $q = Application::with(['student', 'campus', 'grade', 'assignee']);
        if ($s = $request->string('stage')->toString()) {
            $q->where('stage', $s);
        }
        if ($s = $request->string('search')->toString()) {
            $q->where(fn ($w) => $w->where('ref_no', 'like', "%$s%")
                ->orWhereHas('student', fn ($x) => $x->where('first_name', 'like', "%$s%")->orWhere('last_name', 'like', "%$s%"))
                ->orWhereHas('family', fn ($x) => $x->where('name', 'like', "%$s%")));
        }

        return Inertia::render('Admissions/Applications', [
            'applications' => $q->latest()->orderByDesc('id')->paginate(50)->withQueryString()->through(fn ($a) => $this->card($a)),
            'filters' => $request->only(['stage', 'search']),
            'stages' => array_merge(AdmissionStages::columnKeys(), AdmissionStages::endKeys()),
            'stageLabels' => AdmissionStages::labels(),
        ]);
    }

    /** Phase 5 (SIS): the handoff status line on the application, only for schools with SIS on. */
    private function sisLine(Application $application): ?array
    {
        if (! \App\Services\Sis\Sis::enabled()) {
            return null;
        }

        $handoff = \App\Models\Sis\Handoff::with('student:id,student_no,first_name,last_name')->where('application_id', $application->id)->first();
        $user = auth('web')->user();
        $canOpen = (bool) $user?->can('sis_handoff.view');

        return [
            'status' => $handoff?->status,
            'student_no' => $handoff?->student?->student_no,
            'student_name' => $handoff?->student?->fullName(),
            // Paths below /sis. The page adds the school prefix (schoolBase).
            'student_url' => $handoff?->student_id && $canOpen ? '/students/'.$handoff->student_id : null,
            'queue_url' => $canOpen ? '/handoff' : null,
            'error' => $handoff?->error,
        ];
    }

    public function show(Application $application)
    {
        $this->must('applications.view');

        $form = ApplicationForms::formFor($application);
        $canApprove = (bool) auth('web')->user()?->can('applications.approve');

        $canSee = (bool) auth('web')->user()?->can('inbox.view');

        return Inertia::render('Admissions/ApplicationShow', [
            'regulator' => Countries::regulator(Tenant::school()?->country),
            'portal' => \App\Services\Guardians::portalSummary($application->family),
            'canInvite' => (bool) auth('web')->user()?->can('applications.edit'),
            'canSeeMessages' => $canSee,
            'canReply' => (bool) auth('web')->user()?->can('inbox.create'),
            'messages' => $canSee ? \App\Models\Message::where('subject_type', $application->getMorphClass())->where('subject_id', $application->id)
                ->latest('id')->limit(30)->get()->reverse()->values()->map(fn ($m) => [
                    'id' => $m->id, 'direction' => $m->direction, 'body' => $m->body, 'status' => $m->status, 'at' => $m->created_at->format('d M Y H:i'),
                ]) : [],
            'app' => [
                'id' => $application->id,
                'ref' => $application->ref_no,
                'stage' => $application->stage,
                'student' => $application->student->fullName(),
                'dob' => $application->student->date_of_birth?->format('d M Y'),
                'family' => $application->family->name,
                'family_phone' => $application->family->primary_phone,
                'family_id' => $application->family_id,
                'campus' => $application->campus->name,
                'grade' => $application->grade->name,
                'assignee_id' => $application->assignee_id,
                'assignee' => $application->assignee?->name,
                'decision_reason' => $application->decision_reason,
                'year' => \App\Support\YearLabel::format($application->academic_year),
                'checklist' => RegistrationChecklist::forApplication($application),
            ],
            'sis' => $this->sisLine($application),
            'form' => $form ? ['name' => $form->name, 'version' => $form->version, 'steps' => $form->schema['steps'] ?? []] : null,
            'answers' => collect($application->answers ?? [])->except(array_keys(\App\Services\SensitiveAccess::fields($application)))->all(),
            'documents' => $application->documents->filter(fn ($d) => ! $d->documentType?->is_confidential || auth('web')->user()?->can('documents.view_confidential'))->map(fn ($d) => [
                'id' => $d->id, 'type' => $d->documentType->name, 'file' => $d->file_name, 'status' => $d->status,
                'reason' => $d->reason, 'version' => $d->version, 'confidential' => $d->documentType->is_confidential,
                'preview' => $d->storage_path && \App\Services\DocumentFiles::visibleTo(auth('web')->user(), $d) ? "/documents/{$d->id}/file" : null,
            ]),
            'reviews' => $application->reviews->map(fn ($r) => [
                'id' => $r->id, 'reviewer' => $r->reviewer->name, 'total' => $r->total, 'percent' => $r->percent, 'scores' => $r->scores,
                'recommendation' => $r->recommendation, 'comment' => $r->comment,
                'due' => $r->due_on?->format('d M Y'), 'done' => $r->recommendation !== null,
            ]),
            'canDraftOffer' => $application->stage === 'Admission Approved' && (bool) auth('web')->user()?->can('offers.create')
                && !$application->offers->whereIn('status', Offers::OPEN)->count(),
            'offers' => $application->offers->map(fn ($o) => [
                'drafted_by_me' => $o->drafted_by !== null && (int) $o->drafted_by === (int) auth()->id(),
                'id' => $o->id, 'status' => $o->status, 'expires' => $o->expires_on?->format('d M Y'), 'body_en' => $o->body_en,
                'label_key' => $o->status === 'Draft' && $o->approved_by ? 'approved_ready' : Str::slug($o->status, '_'),
                'letter_url' => '/offers/'.$o->id.'/letter', 'editable' => $o->status === 'Pending approval',
                'body_ar' => $o->body_ar, 'expires_iso' => $o->expires_on?->format('Y-m-d'),
                'conditions' => $o->conditions->map(fn ($c) => [
                    'id' => $c->id, 'text' => $c->text_en, 'due' => $c->due_on?->format('d M Y'), 'met' => $c->met_at !== null,
                    'waived' => filled($c->override_reason), 'satisfied' => $c->isSatisfied(),
                ])->values(),
            ]),
            'invoices' => $application->invoices->map(fn ($i) => [
                'id' => $i->id, 'number' => $i->number, 'total' => Tenant::school()->formatMoney($i->total_minor), 'status' => $i->status, 'kind' => $i->kind,
            ]),
            'histories' => $application->histories->map(fn ($h) => [
                'from' => $h->from_stage, 'to' => $h->to_stage, 'reason' => $h->reason,
                'user' => $h->user?->name ?? 'System', 'at' => $h->created_at->format('d M Y H:i'),
            ]),
            'timeline' => $application->activities()->limit(30)->get()->map(fn ($a) => [
                'type' => $a->type, 'body' => $a->body, 'at' => $a->created_at->diffForHumans(),
            ]),
            'documentTypes' => DocumentType::orderBy('name')->get(['id', 'name']),
            'reviewers' => User::role('Academic reviewer')->orderBy('name')->get(['id', 'name']),
            'stages' => AdmissionStages::columnKeys(),
            'stageLabels' => AdmissionStages::labels(),
            'transitions' => array_values(array_filter(AdmissionStages::transitions()[$application->stage] ?? [], fn ($s) => $canApprove || !in_array($s, Pipeline::APPROVAL_STAGES, true))),
            'canDial' => (bool) auth('web')->user()?->can('calls.dial'),
            'rubric' => ($rubric = \App\Services\Assessments::rubricFor($application)) ? [
                'id' => $rubric->id, 'name' => $rubric->name, 'pass' => $rubric->pass_percent, 'criteria' => $rubric->criteria,
            ] : null,
            'canApprove' => $canApprove,
            'seat' => $this->seatInfo($application),
            'feeQuote' => Finance::quote($application),
            'nextAction' => NextAction::for($application, auth('web')->user()),
            'readiness' => [
                'warnings' => AdmissionsFlow::approvalWarnings($application),
                'missing_fields' => ApplicationForms::missingRequired($application),
                'reviews_done' => $application->reviews->whereNotNull('recommendation')->count(),
                'reviews_assigned' => $application->reviews->count(),
            ],
            'enrolment' => $this->enrolmentInfo($application),
            'appointments' => Appointment::where('subject_type', $application->getMorphClass())->where('subject_id', $application->id)
                ->orderBy('starts_at')->get()->map(fn ($a) => [
                    'id' => $a->id, 'title' => $a->title, 'type' => $a->type, 'starts_at' => $a->starts_at->format('d M Y H:i'),
                    'status' => $a->status, 'mine' => $a->assignee_id === auth()->id(),
                ]),
            'aiSummary' => Ai::enabled() ? Ai::summarise($application) : null,
            'aiNext' => Ai::nextSteps($application),
            'corrections' => \App\Models\CorrectionRequest::where('application_id', $application->id)->latest('id')->get()->map(fn ($c) => [
                'id' => $c->id, 'note' => $c->note, 'status' => $c->status,
                'fields' => collect($c->fields)->map(fn ($k) => collect(\App\Services\CorrectionRequests::fieldsFor($application))->firstWhere('key', $k)['label'] ?? $k)->values(),
                'documents' => count($c->documents ?? []),
                'at' => $c->created_at->format('d M Y H:i'), 'resolved' => $c->resolved_at?->format('d M Y H:i'),
            ]),
            'references' => \App\Models\ReferenceRequest::where('application_id', $application->id)->latest('id')->get()->map(fn ($r) => [
                'id' => $r->id, 'name' => $r->referee_name, 'status' => $r->status, 'sent' => $r->sent_at?->format('d M Y'),
                'submitted' => $r->submitted_at?->format('d M Y'), 'expires' => $r->expires_at?->format('d M Y'),
                'answers' => auth('web')->user()?->can('documents.view_confidential') ? $r->answers : null,
            ]),
            'requestable' => [
                'fields' => \App\Services\CorrectionRequests::fieldsFor($application),
                'documents' => $application->documents->map(fn ($d) => ['id' => $d->id, 'type' => $d->documentType->name])->values(),
            ],
            'officers' => Assignment::officerQuery(Tenant::id())->orderBy('users.name')->get(['users.id', 'users.name']),
        ]);
    }

    /** Drag from one stage to another. Permission, transition and history are checked in the service. */
    /** Moves an inquiry card to another column. Goes through the same status rules as the inquiry page. */
    public function moveInquiry(Request $request, Inquiry $inquiry)
    {
        $this->must('inquiries.edit');
        $data = $request->validate([
            'stage' => 'required|string',
            'lost_reason' => 'nullable|string|max:60',
            'lost_note' => 'nullable|string|max:255',
        ]);

        $status = array_search($data['stage'], Inquiry::STATUS_STAGE, true);
        if ($status === false) {
            return back()->withErrors(['stage' => __('admissions.inquiry.column_not_allowed')]);
        }
        if ($status === 'Lost' && blank($data['lost_reason'] ?? null)) {
            return back()->withErrors(['lost_reason' => __('admissions.inquiry.lost_from_inquiry_page')]);
        }

        \App\Services\Inquiries::changeStatus($inquiry, $status, $request->user()->id, $data['lost_reason'] ?? null, $data['lost_note'] ?? null);

        return back();
    }

    public function move(Request $request, Application $application)
    {
        $this->must('applications.edit');
        $data = $request->validate(['stage' => 'required|string', 'reason' => 'nullable|string|max:200']);
        $from = $application->stage;
        $reason = trim((string) ($data['reason'] ?? ''));

        // The stage menu runs the same checks as the Enrol button, so it cannot be used to skip them.
        if ($data['stage'] === 'Enrolled') {
            $this->must('applications.approve');

            return $this->runEnrol($request, $application, null, $data['reason'] ?? null);
        }

        $missing = $data['stage'] === 'Application Submitted' && $from === 'Application Started'
            ? ApplicationForms::missingRequired($application) : [];
        if ($missing && mb_strlen($reason) < 10) {
            return back()->withErrors(['reason' => __('admissions_flow.submit_missing', ['fields' => implode(', ', $missing)])]);
        }
        $withdraws = $data['stage'] === 'Withdrawn' && $from === 'Enrolled';
        if ($withdraws && mb_strlen($reason) < 10) {
            return back()->withErrors(['reason' => __('admissions_flow.withdraw_reason')]);
        }

        // Staff can mark an offer accepted without the family's response, but only with a reason. The
        // reason goes into the stage history and the activity log, so the override can be audited.
        $overridesFamily = $data['stage'] === 'Offer Accepted' && $application->stage === 'Offer Sent';
        if ($overridesFamily && mb_strlen(trim((string) ($data['reason'] ?? ''))) < 10) {
            return back()->withErrors(['reason' => __('ui.pipeline.give_a_reason_of_at')]);
        }

        try {
            Pipeline::move($application, $data['stage'], $request->user()->id, $data['reason'] ?? null);
            if ($data['stage'] === 'Application Submitted' && $from === 'Application Started') {
                $application->update(['submitted_at' => $application->submitted_at ?? now()]);
                if ($missing) {
                    Activities::log($application, 'system', __('admissions_flow.submitted_with_missing', ['fields' => implode(', ', $missing), 'reason' => $reason], 'en'), $request->user()->id);
                }
            }
            if ($overridesFamily) {
                Activities::log($application, 'system', 'Offer marked accepted by '.$request->user()->name.' without the family\'s response. Reason: '.trim($data['reason']), $request->user()->id);
                if ($open = $application->offers()->where('status', 'Sent')->first()) {
                    Offers::transition($open, 'Accepted', $request->user()->id, trim($data['reason']), ['responded_at' => now()]);
                }
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors());
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            return back()->withErrors(['stage' => $e->getMessage()]);
        }

        $done = $this->ok(__('ui.pipeline.moved_to', ['stage' => \App\Services\AdmissionStages::labels()[$data['stage']] ?? $data['stage']]));
        if ($withdraws && Sis::enabled() && Handoff::where('application_id', $application->id)->exists()) {
            $done->with('warning', __('admissions_flow.withdraw_sis_note'));
        }

        return $done;
    }

    public function assign(Request $request, Application $application)
    {
        $this->must('applications.assign');
        $data = $request->validate(['assignee_id' => ['nullable', 'integer', new SchoolStaff]]);
        $old = (int) $application->assignee_id;
        $application->update(['assignee_id' => $data['assignee_id'] ?? null]);
        if ((int) $application->assignee_id !== $old) {
            CrmNotify::applicationAssigned($application, auth()->id());
        }
        Activities::log($application, 'system', 'Reassigned to '.(User::find($data['assignee_id'] ?? 0)?->name ?? 'nobody'));

        return $this->ok(__('ui.pipeline.assigned'));
    }

    public function updateChecklist(Request $request, Application $application)
    {
        $this->must('applications.edit');
        $items = collect(RegistrationChecklist::items());
        $data = $request->validate(['item' => ['required', 'string', Rule::in($items->pluck('key')->all())], 'done' => 'required|boolean']);
        $list = $application->checklist ?? [];
        $key = $data['item'];
        $list[$key] = (bool) $data['done'];
        // Ticks saved under the old labels must not keep an unticked item ticked.
        unset($list[RegistrationChecklist::LEGACY_LABELS[$key] ?? ''], $list[$items->firstWhere('key', $key)['label_en']]);
        $application->update(['checklist' => $list]);

        return $this->ok(__('admissions_flow.checklist_updated'));
    }

    public function review(Request $request, Application $application)
    {
        $this->must('reviews.create');

        if ($rubric = \App\Services\Assessments::rubricFor($application)) {
            $data = $request->validate([
                'answers' => 'required|array',
                'recommendation' => 'required|in:Accept,Waitlist,Reject',
                'comment' => 'nullable|string|max:900',
            ]);
            try {
                $result = \App\Services\Assessments::score($rubric, $data['answers']);
            } catch (\InvalidArgumentException $e) {
                throw \Illuminate\Validation\ValidationException::withMessages(['answers' => $e->getMessage()]);
            }
            Review::updateOrCreate(
                ['application_id' => $application->id, 'reviewer_id' => $request->user()->id],
                [
                    'rubric_id' => $rubric->id, 'scores' => $data['answers'], 'total' => (int) round($result['percent']),
                    'percent' => $result['percent'], 'recommendation' => $data['recommendation'], 'comment' => $data['comment'] ?? null,
                ],
            );
            Activities::log($application, 'note', 'Review submitted: '.$data['recommendation'].' ('.$result['percent'].'% on '.$rubric->name.')');

            return $this->ok(__('ui.pipeline.review_saved'));
        }

        $data = $request->validate([
            'academic' => 'required|integer|min:0|max:10',
            'readiness' => 'required|integer|min:0|max:10',
            'fit' => 'required|integer|min:0|max:10',
            'recommendation' => 'required|in:Accept,Waitlist,Reject',
            'comment' => 'nullable|string|max:900',
        ]);
        $scores = collect($data)->only(['academic', 'readiness', 'fit'])->all();
        Review::updateOrCreate(
            ['application_id' => $application->id, 'reviewer_id' => $request->user()->id],
            ['scores' => $scores, 'total' => array_sum($scores), 'recommendation' => $data['recommendation'], 'comment' => $data['comment'] ?? null],
        );
        Activities::log($application, 'note', 'Review submitted: '.$data['recommendation'].' ('.array_sum($scores).'/30)');

        return $this->ok(__('ui.pipeline.review_saved'));
    }

    /** Printable offer letter (bilingual). Print to PDF from the browser. Needs permission to view applications. */
    public function offerLetter(Offer $offer)
    {
        $this->must('applications.view');
        $offer->loadMissing('application.student', 'application.grade', 'application.campus', 'conditions');
        $app = $offer->application;

        return response()->view('letters.offer', [
            'school' => \App\Support\Tenant::school()->name,
            'ref' => $app->ref_no,
            'student' => $app->student->fullName(),
            'grade' => $app->grade?->name,
            'campus' => $app->campus?->name,
            'expires' => $offer->expires_on?->format('d M Y'),
            'bodyEn' => $offer->body_en,
            'bodyAr' => $offer->body_ar,
            'conditionsEn' => $offer->conditions->map(fn ($c) => $c->text_en.($c->due_on ? ' (by '.$c->due_on->format('d M Y').')' : ''))->all(),
            'conditionsAr' => $offer->conditions->map(fn ($c) => ($c->text_ar ?: $c->text_en).($c->due_on ? ' ('.$c->due_on->format('d M Y').')' : ''))->all(),
            'fees' => Finance::quote($app),
        ]);
    }

    public function reviewerAssign(Request $request, Application $application)
    {
        $this->must('applications.assign');
        $data = $request->validate([
            'reviewer_ids' => 'required|array|min:1|max:3', 'reviewer_ids.*' => ['integer', 'distinct', new SchoolStaff],
            'due_on' => 'nullable|date|after_or_equal:today',
        ]);
        $users = User::whereIn('id', $data['reviewer_ids'])->get()->filter(fn (User $u) => $u->can('reviews.create'));
        abort_if($users->count() !== count($data['reviewer_ids']), 404);
        foreach ($users as $user) {
            $review = Review::firstOrCreate(
                ['application_id' => $application->id, 'reviewer_id' => $user->id],
                ['scores' => [], 'total' => 0, 'due_on' => $data['due_on'] ?? null, 'assigned_at' => now()],
            );
            if ($review->wasRecentlyCreated) {
                $user->notify(new ReviewerAssigned($application, $review->due_on));
            }
        }
        Activities::log($application, 'system', 'Reviewers assigned: '.count($data['reviewer_ids']));

        return $this->ok(__('admissions_flow.reviewers_assigned'));
    }

    public function decide(Request $request, Application $application)
    {
        $this->must('applications.approve');
        $data = $request->validate([
            'decision' => 'required|in:approve,reject,waitlist',
            'reason' => 'required_unless:decision,approve|nullable|string|max:200',
            'acknowledge_warnings' => 'nullable|boolean',
        ]);
        $map = ['approve' => 'Admission Approved', 'reject' => 'Rejected', 'waitlist' => 'Waitlisted'];

        $reason = $data['reason'] ?? 'Approved by admissions';
        if ($data['decision'] === 'approve' && ($warnings = AdmissionsFlow::approvalWarnings($application))) {
            if (! $request->boolean('acknowledge_warnings')) {
                return back()->withErrors(['decision' => __('admissions_flow.approve_warnings', ['items' => implode('; ', array_column($warnings, 'text'))])]);
            }
            // Written into the stage history, so an approval with open items can be traced.
            $reason = __('admissions_flow.approved_with_open', ['items' => implode('; ', array_column($warnings, 'key'))], 'en');
        }

        try {
            Pipeline::move($application, $map[$data['decision']], $request->user()->id, $reason);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors(['decision' => collect($e->errors())->flatten()->first()]);
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            return back()->withErrors(['decision' => $e->getMessage()]);
        }

        return $this->ok(__('ui.pipeline.decision_recorded', ['decision' => \App\Services\AdmissionStages::labels()[$map[$data['decision']]] ?? $map[$data['decision']]]));
    }

    public function documentReview(Request $request, Document $document)
    {
        $this->must('documents.edit');
        $data = $request->validate(['status' => 'required|in:Verified,Rejected', 'reason' => 'required_if:status,Rejected|nullable|string|max:200']);

        $document->update([
            'status' => $data['status'],
            'reason' => $data['status'] === 'Rejected' ? $data['reason'] : null,
            'reviewed_by' => $request->user()->id,
        ]);
        Activities::log($document->application, 'system', "Document {$document->documentType->name} {$data['status']}".($data['reason'] ? ': '.$data['reason'] : ''));

        if ($data['status'] === 'Rejected') {
            $family = $document->application->family;
            $m = MessageTemplates::forRecipient('admissions.document.reupload', ['document.name' => $document->documentType->name, 'document.reason' => $data['reason']], $family);
            Messaging::send('whatsapp', $document->application, $family?->primary_phone, $m['subject'], $m['body'], 'doc-reject:'.$document->id.':'.$document->version, purpose: Messaging::TRANSACTIONAL);
            Messaging::send('email', $document->application, $family?->primary_email, $m['subject'], $m['body'], 'doc-reject-email:'.$document->id.':'.$document->version, purpose: Messaging::TRANSACTIONAL);
            Automation::fire('document.rejected', $document, ['event' => 'v'.$document->version]);
        }

        return $this->ok(__($data['status'] === 'Verified' ? 'ui.pipeline.document_verified' : 'ui.pipeline.document_rejected'));
    }

    public function offerCreate(Request $request, Application $application)
    {
        $this->must('offers.create');
        if ($application->stage !== 'Admission Approved') {
            return back()->withErrors(['offer' => __('admissions.offers.create_wrong_stage')]);
        }
        if ($application->offers()->whereIn('status', Offers::OPEN)->exists()) {
            return back()->withErrors(['offer' => __('admissions.offers.already_open')]);
        }
        $school = Tenant::school();
        $offer = Offer::create([
            'application_id' => $application->id,
            'status' => 'Pending approval',
            'body_en' => "Dear {$application->family->name},\n\nWe are pleased to offer {$application->student->fullName()} a place in {$application->grade->name} at {$school->name}, {$application->campus->name} campus, for the academic year ".\App\Support\YearLabel::format($application->academic_year, $school).".\n\nPlease accept within 14 days.",
            'body_ar' => "عزيزي {$application->family->name}،\n\nيسرنا أن نقدم لـ {$application->student->fullName()} مقعداً في {$application->grade->name} في {$school->name}، فرع {$application->campus->name}، للعام الدراسي ".\App\Support\YearLabel::format($application->academic_year, $school, true).".\n\nيرجى القبول خلال 14 يوماً.",
            'expires_on' => now()->addDays(14),
            'drafted_by' => auth()->id(),
        ]);
        OfferStatusHistory::create(['offer_id' => $offer->id, 'user_id' => auth()->id(), 'from_status' => null, 'to_status' => 'Pending approval']);
        Activities::log($application, 'system', 'Offer drafted, waiting for principal approval.');
        $approvers = User::permission('offers.approve')->whereHas('schools', fn ($q) => $q->where('schools.id', Tenant::id()))
            ->where('id', '!=', $request->user()->id)->get();
        Notification::send($approvers, new OfferAwaitingApproval($offer));

        return $this->ok(__('admissions_flow.offer_drafted'));
    }

    public function offerApprove(Offer $offer)
    {
        $this->must('offers.approve');
        if ($offer->status !== 'Pending approval') {
            return back()->withErrors(['offer' => __('admissions.offers.not_pending')]);
        }
        if ($offer->drafted_by !== null && (int) $offer->drafted_by === (int) auth()->id()) {
            return back()->withErrors(['offer' => __('admissions.offers.approver_is_drafter')]);
        }
        Offers::transition($offer, 'Draft', auth()->id(), null, ['approved_by' => auth()->id()]);
        Activities::log($offer->application, 'system', 'Offer approved by '.auth()->user()->name);

        return $this->ok(__('admissions_flow.offer_approved'));
    }

    /** The text and expiry can change only before the principal approves. */
    public function offerUpdate(Request $request, Offer $offer)
    {
        $this->must('offers.create');
        if ($offer->status !== 'Pending approval') {
            return back()->withErrors(['offer' => __('admissions_flow.offer_locked')]);
        }
        $data = $request->validate([
            'body_en' => 'required|string|max:5000', 'body_ar' => 'nullable|string|max:5000', 'expires_on' => 'required|date|after:today',
        ]);
        $data['body_ar'] = $data['body_ar'] ?? '';
        $offer->update($data);
        Activities::log($offer->application, 'system', __('admissions_flow.offer_edited', [], 'en'), $request->user()->id);

        return $this->ok(__('admissions_flow.offer_saved'));
    }

    public function offerSend(Offer $offer)
    {
        $this->must('offers.send');
        if ($offer->status !== 'Draft' || !$offer->approved_by) {
            return back()->withErrors(['offer' => __('admissions.offers.not_ready_to_send')]);
        }
        // The stage moves first, so an offer is never marked Sent when the move is refused.
        try {
            DB::transaction(function () use ($offer) {
                Pipeline::move($offer->application, 'Offer Sent', auth()->id(), 'Offer sent to parent');
                Offers::transition($offer, 'Sent', auth()->id(), null, ['sent_at' => now()]);
            });
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors(['offer' => __('admissions.offers.send_failed', ['reason' => collect($e->errors())->flatten()->first()])]);
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            return back()->withErrors(['offer' => __('admissions.offers.send_failed', ['reason' => $e->getMessage()])]);
        }
        $family = $offer->application->family;
        $lang = MessageTemplates::languageOf($family);
        $letter = ($lang === 'ar' && $offer->body_ar) ? $offer->body_ar : $offer->body_en;
        $m = MessageTemplates::render('admissions.offer.sent', ['offer.letter' => $letter], [$lang]);
        $message = Messaging::send('email', $offer->application, $family?->primary_email, $m['subject'], $m['body'], 'offer:'.$offer->id, auth()->id(), purpose: Messaging::TRANSACTIONAL);
        if ($g = \App\Services\Guardians::ensureForApplication($offer->application)) {
            \App\Services\Guardians::invite($g, 'offer:'.$offer->id, auth()->id());
        }

        return match ($message?->status) {
            'Not configured' => back()->with('error', __('messaging.flash.offer_saved_not_sent')),
            'Failed' => back()->with('error', __('messaging.flash.offer_saved_failed')),
            default => $this->ok(__('messaging.flash.offer_sent')),
        };
    }

    public function enrol(Request $request, Application $application)
    {
        $this->must('applications.approve');
        $data = $request->validate(['section_id' => 'nullable|integer', 'override_reason' => 'nullable|string|max:200']);

        return $this->runEnrol($request, $application, $data['section_id'] ?? null, $data['override_reason'] ?? null);
    }

    private function runEnrol(Request $request, Application $application, ?int $sectionId, ?string $overrideReason)
    {
        try {
            AdmissionsFlow::enrol($application, $request->user(), $sectionId, $overrideReason);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return $this->ok(__('admissions_flow.enrolled'));
    }

    public function reserve(Request $request, Application $application)
    {
        $this->must('seats.edit');
        $result = Seats::reserve($application);
        if (!$result['ok'] && !empty($result['waitlist'])) {
            return back()->withErrors(['seat' => $result['reason'].' '.__('admissions.seats.offer_waitlist')])->with('offer_waitlist', true);
        }
        Activities::log($application, 'system', $result['reason']);

        return $result['ok'] ? $this->ok($result['reason']) : back()->withErrors(['seat' => $result['reason']]);
    }

    public function waitlist(Application $application)
    {
        $this->must('seats.edit');
        $res = Seats::addToWaitlist($application);
        if ($res === null) {
            return back()->withErrors(['seat' => __('admissions.seats.no_capacity')]);
        }
        if ($res['created']) {
            Activities::log($application, 'system', 'Added to the waitlist at position '.$res['entry']->position, auth()->id());
        }

        return $this->ok(__($res['created'] ? 'admissions.seats.waitlisted' : 'admissions.seats.already_waitlisted', ['position' => $res['entry']->position]));
    }

    /** What the Enrolment card needs: sections, the held seat, and what still blocks enrolment. */
    private function enrolmentInfo(Application $a): array
    {
        return [
            'sections' => Sections::forGrade($a->campus_id, $a->grade_id, (int) $a->academic_year)
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'free' => $s->free()])->values(),
            'reservation' => SeatReservation::where('application_id', $a->id)->where('status', 'Active')
                ->where('expires_at', '>', now())->first()?->expires_at->format('d M Y'),
            'unpaid' => AdmissionsFlow::unpaidInvoices($a)->count(),
            'checklistOpen' => RegistrationChecklist::openRequired($a),
            'canEnrol' => in_array($a->stage, AdmissionsFlow::ENROLLABLE, true),
        ];
    }

    private function card(Application $a): array
    {
        return [
            'id' => $a->id,
            'ref' => $a->ref_no,
            'student' => $a->student->fullName(),
            'family' => $a->family->name,
            'stage' => $a->stage,
            'grade' => $a->grade->name,
            'campus' => $a->campus->name,
            'assignee' => $a->assignee?->name,
            'assignee_id' => $a->assignee_id,
        ];
    }

    /** An inquiry with no application yet. Opens the inquiry; it cannot be dragged. */
    private function inquiryCard(Inquiry $i): array
    {
        return [
            'id' => $i->id,
            'kind' => 'inquiry',
            'ref' => $i->ref_no,
            'student' => $i->child_name,
            'family' => $i->parent_name,
            'stage' => Inquiry::STATUS_STAGE[$i->status] ?? 'New Inquiry',
            'grade' => $i->grade?->name ?? '',
            'campus' => $i->campus?->name ?? '',
            'assignee' => $i->assignee?->name,
            'assignee_id' => $i->assignee_id,
        ];
    }

    private function seatInfo(Application $a): ?array
    {
        $cap = \App\Models\SeatCapacity::where('campus_id', $a->campus_id)->where('grade_id', $a->grade_id)->where('academic_year', $a->academic_year)->first();

        return $cap ? ['max' => $cap->max_seats, 'available' => $cap->availableSeats(), 'grade' => $a->grade->name] : null;
    }
}
