<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Inquiry;
use App\Services\AdmissionStages;
use App\Models\ApplicationForm;
use App\Models\Campus;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Grade;
use App\Models\Offer;
use App\Models\Review;
use App\Models\User;
use App\Services\Activities;
use App\Services\Ai;
use App\Services\Automation;
use App\Services\Messaging;
use App\Services\Pipeline;
use App\Services\Seats;
use App\Services\SisExport;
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
    /** Kanban board, one column per stage. */
    /** Inquiry status => pipeline column. Rejected and Waitlisted are ended stages, shown in the ended list. */
    private const INQUIRY_COLUMNS = [
        'New' => 'New Inquiry',
        'Contacted' => 'Contacted',
        'Follow-up' => 'Follow-up',
        'Tour Booked' => 'School Visit Booked',
        'Application Started' => 'Application Started',
        'Enrolled' => 'Enrolled',
        'Waitlisted' => 'Waitlisted',
        'Lost' => 'Rejected',
    ];

    public function board(Request $request)
    {
        $this->must('applications.view');

        $apps = Application::with(['student', 'campus', 'grade', 'assignee'])->get();

        // Inquiries that have no application yet show in the column for their status, so they are not lost.
        $converted = Application::whereNotNull('inquiry_id')->pluck('inquiry_id');
        $newInquiries = Inquiry::with(['campus', 'grade', 'assignee'])
            ->whereIn('status', array_keys(self::INQUIRY_COLUMNS))
            ->whereNotIn('id', $converted)
            ->latest()
            ->limit(200)
            ->get();

        $columns = collect(AdmissionStages::columnKeys())->map(function ($stage) use ($apps, $newInquiries) {
            $cards = $apps->where('stage', $stage)->values()->map(fn ($a) => $this->card($a));
            $inquiryCards = $newInquiries
                ->filter(fn ($i) => (self::INQUIRY_COLUMNS[$i->status] ?? null) === $stage)
                ->map(fn ($i) => $this->inquiryCard($i));

            return ['stage' => $stage, 'cards' => $cards->concat($inquiryCards)->values()];
        })->values();

        $endKeys = AdmissionStages::endKeys();
        $ended = $apps->whereIn('stage', $endKeys)->values()->map(fn ($a) => $this->card($a))
            ->concat($newInquiries->filter(fn ($i) => in_array(self::INQUIRY_COLUMNS[$i->status] ?? null, $endKeys, true))
                ->map(fn ($i) => $this->inquiryCard($i)))
            ->values();

        return Inertia::render('Admissions/Pipeline', [
            'columns' => $columns,
            'ended' => $ended,
            'canApprove' => (bool) $request->user()?->can('applications.approve'),
            'stages' => AdmissionStages::columnKeys(),
            'stageLabels' => AdmissionStages::labels(),
        ]);
    }

    public function index()
    {
        $this->must('applications.view');

        return Inertia::render('Admissions/Applications', [
            'applications' => Application::with(['student', 'campus', 'grade', 'assignee'])->latest()->get()
                ->map(fn ($a) => $this->card($a)),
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

        $form = $application->form ?? ApplicationForm::where('audience', 'parent')->where('status', 'published')->latest('version')->first();
        $canApprove = (bool) auth('web')->user()?->can('applications.approve');

        $canSee = (bool) auth('web')->user()?->can('inbox.view');

        return Inertia::render('Admissions/ApplicationShow', [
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
                'year' => $application->academic_year,
                'checklist' => $this->checklistItems($application),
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
            ]),
            'canDraftOffer' => $application->stage === 'Admission Approved' && (bool) auth('web')->user()?->can('offers.create')
                && !$application->offers->whereIn('status', Offers::OPEN)->count(),
            'offers' => $application->offers->map(fn ($o) => [
                'drafted_by_me' => $o->drafted_by !== null && (int) $o->drafted_by === (int) auth()->id(),
                'id' => $o->id, 'status' => $o->status, 'expires' => $o->expires_on?->format('d M Y'), 'body_en' => $o->body_en,
                'conditions' => $o->conditions->map(fn ($c) => [
                    'id' => $c->id, 'text' => $c->text_en, 'due' => $c->due_on?->format('d M Y'), 'met' => $c->met_at !== null,
                    'waived' => filled($c->override_reason), 'satisfied' => $c->isSatisfied(),
                ])->values(),
            ]),
            'invoices' => $application->invoices->map(fn ($i) => [
                'id' => $i->id, 'number' => $i->number, 'total' => Tenant::school()->formatMoney($i->total_minor), 'status' => $i->status,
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
            'aiSummary' => Ai::summarise($application),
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
            'officers' => User::role(['Admissions officer', 'Admissions manager'])->orderBy('name')->get(['id', 'name']),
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

        $status = array_search($data['stage'], self::INQUIRY_COLUMNS, true);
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

        // Staff can mark an offer accepted without the family's response, but only with a reason. The
        // reason goes into the stage history and the activity log, so the override can be audited.
        $overridesFamily = $data['stage'] === 'Offer Accepted' && $application->stage === 'Offer Sent';
        if ($overridesFamily && mb_strlen(trim((string) ($data['reason'] ?? ''))) < 10) {
            return back()->withErrors(['reason' => 'Give a reason of at least 10 characters. It is recorded with this override.']);
        }

        try {
            Pipeline::move($application, $data['stage'], $request->user()->id, $data['reason'] ?? null);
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

        return $this->ok('Moved to '.$data['stage'].'.');
    }

    public function assign(Request $request, Application $application)
    {
        $this->must('applications.assign');
        $data = $request->validate(['assignee_id' => ['nullable', 'integer', new SchoolStaff]]);
        $application->update(['assignee_id' => $data['assignee_id'] ?? null]);
        Activities::log($application, 'system', 'Reassigned to '.(User::find($data['assignee_id'] ?? 0)?->name ?? 'nobody'));

        return $this->ok('Assigned.');
    }

    public function updateChecklist(Request $request, Application $application)
    {
        $this->must('applications.edit');
        $data = $request->validate(['item' => 'required|string', 'done' => 'required|boolean']);
        $list = $application->checklist ?? [];
        $list[$data['item']] = $data['done'];
        $application->update(['checklist' => $list]);

        return $this->ok('Checklist updated.');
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

            return $this->ok('Review saved.');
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

        return $this->ok('Review saved.');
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
        ]);
    }

    public function reviewerAssign(Request $request, Application $application)
    {
        $this->must('applications.assign');
        $data = $request->validate(['reviewer_ids' => 'required|array|min:1|max:3', 'reviewer_ids.*' => ['integer', 'distinct', new SchoolStaff]]);
        foreach ($data['reviewer_ids'] as $id) {
            Review::firstOrCreate(['application_id' => $application->id, 'reviewer_id' => $id], ['scores' => [], 'total' => 0]);
        }
        Activities::log($application, 'system', 'Reviewers assigned: '.count($data['reviewer_ids']));

        return $this->ok('Reviewers assigned.');
    }

    public function decide(Request $request, Application $application)
    {
        $this->must('applications.approve');
        $data = $request->validate([
            'decision' => 'required|in:approve,reject,waitlist',
            'reason' => 'required_unless:decision,approve|nullable|string|max:200',
        ]);
        $map = ['approve' => 'Admission Approved', 'reject' => 'Rejected', 'waitlist' => 'Waitlisted'];

        try {
            Pipeline::move($application, $map[$data['decision']], $request->user()->id, $data['reason'] ?? 'Approved by admissions');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors(['decision' => collect($e->errors())->flatten()->first()]);
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            return back()->withErrors(['decision' => $e->getMessage()]);
        }

        return $this->ok('Decision recorded: '.$map[$data['decision']].'.');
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
            Messaging::send('whatsapp', $document->application, null, 'Document needs a new upload',
                "Please re-upload your {$document->documentType->name}: {$data['reason']}", 'doc-reject:'.$document->id.':'.$document->version);
            Messaging::send('email', $document->application, $document->application->family->primary_email, 'Document needs a new upload',
                "Please re-upload your {$document->documentType->name}: {$data['reason']}", 'doc-reject-email:'.$document->id.':'.$document->version);
            Automation::fire('document.rejected', $document, ['event' => 'v'.$document->version]);
        }

        return $this->ok('Document '.$data['status'].'.');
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
            'body_en' => "Dear {$application->family->name},\n\nWe are pleased to offer {$application->student->fullName()} a place in {$application->grade->name} at {$school->name}, {$application->campus->name} campus, for the academic year {$application->academic_year}.\n\nPlease accept within 14 days.",
            'body_ar' => "عزيزي {$application->family->name}،\n\nيسرنا أن نقدم لـ {$application->student->fullName()} مقعداً في {$application->grade->name} في {$school->name}، فرع {$application->campus->name}، للعام الدراسي {$application->academic_year}.\n\nيرجى القبول خلال 14 يوماً.",
            'expires_on' => now()->addDays(14),
            'drafted_by' => auth()->id(),
        ]);
        OfferStatusHistory::create(['offer_id' => $offer->id, 'user_id' => auth()->id(), 'from_status' => null, 'to_status' => 'Pending approval']);
        Activities::log($application, 'system', 'Offer drafted, waiting for principal approval.');

        return $this->ok('Offer drafted. It needs principal approval before it goes out.');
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

        return $this->ok('Offer approved. You can send it now.');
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
        Messaging::send('email', $offer->application, $offer->application->family->primary_email, 'Your admission offer', $offer->body_en, 'offer:'.$offer->id, auth()->id());
        if ($g = \App\Services\Guardians::ensureForApplication($offer->application)) {
            \App\Services\Guardians::invite($g, 'offer:'.$offer->id, auth()->id());
        }

        return $this->ok('Offer sent to the parent.');
    }

    public function enrol(Request $request, Application $application)
    {
        $this->must('applications.approve');
        $data = $request->validate(['checklist_confirmed' => 'accepted']);

        try {
            Pipeline::move($application, 'Enrolled', $request->user()->id, 'Registration checklist complete');
        } catch (\Throwable $e) {
            return back()->withErrors(['stage' => $e->getMessage()]);
        }
        SisExport::run($application);

        return $this->ok('Enrolled. The SIS export is logged.');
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

    private function checklistItems(Application $a): array
    {
        $defaults = ['Birth certificate', 'Passport copy', 'Emirates ID or Iqama', 'Previous school report', 'Vaccination record'];
        $saved = $a->checklist ?? [];

        return collect($defaults)->map(fn ($item) => ['item' => $item, 'done' => (bool) ($saved[$item] ?? false)])->values()->all();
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
            'stage' => self::INQUIRY_COLUMNS[$i->status] ?? 'New Inquiry',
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
