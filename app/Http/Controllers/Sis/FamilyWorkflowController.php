<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\ConferenceEvent;
use App\Models\Sis\ConferenceSlot;
use App\Models\Sis\ConsentForm;
use App\Models\Sis\DocumentRequest;
use App\Models\Sis\Notice;
use App\Models\Sis\SchoolLetter;
use App\Models\Student;
use App\Services\Sis\FamilyWorkflows;
use App\Services\Sis\Sis;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\SisSections;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Staff side of family workflows: conferences, consents, letters and document requests. */
class FamilyWorkflowController extends Controller
{
    public function index(Request $request)
    {
        $this->mustAny(['sis_families.view', 'sis_families.conferences']);
        Sis::assertEnabled();
        $user = $request->user('web');
        $year = Sis::currentYear();
        // A subject teacher with only sis_families.conferences sees their own slots, and no letters, consents or documents.
        $full = (bool) $user->can('sis_families.view');
        $events = ConferenceEvent::with(['slots' => fn ($q) => $full ? $q : $q->where('teacher_id', $user->id), 'slots.teacher:id,name', 'slots.student:id,first_name,last_name'])
            ->when(! $full, fn ($q) => $q->whereHas('slots', fn ($s) => $s->where('teacher_id', $user->id)));

        return Inertia::render('Sis/Families/Index', [
            'canEdit' => (bool) $user->can('sis_families.edit'),
            'canViewFamilies' => $full,
            'events' => (clone $events)->orderByDesc('event_date')->limit(10)->get()->map(fn (ConferenceEvent $e) => [
                    'id' => $e->id, 'title' => $e->title, 'date' => $e->event_date->toDateString(), 'cancelled' => $e->cancelled_at !== null,
                    'slots' => $e->slots->map(fn ($s) => [
                        'id' => $s->id, 'teacher' => $s->teacher?->name, 'start' => substr((string) $s->starts_at, 0, 5),
                        'end' => substr((string) $s->ends_at, 0, 5), 'room' => $s->room, 'booked' => $s->booked_at !== null,
                        'student' => $s->student?->fullName(), 'mine' => $s->teacher_id === $user->id,
                    ])->values(),
                ])->values(),
            'teachers' => $full ? SisSections::teacherOptions()->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->values() : [['id' => $user->id, 'name' => $user->name]],
            'me' => ['id' => $user->id, 'name' => $user->name],
            'consents' => ! $full ? [] : ConsentForm::withCount(['responses as pending' => fn ($q) => $q->where('status', 'pending'), 'responses as signed' => fn ($q) => $q->where('status', 'signed'), 'responses as declined' => fn ($q) => $q->where('status', 'declined')])
                ->orderByDesc('id')->limit(20)->get()->map(fn (ConsentForm $f) => [
                    'id' => $f->id, 'title' => $f->title, 'dueOn' => $f->due_on?->toDateString(),
                    'pending' => $f->pending, 'signed' => $f->signed, 'declined' => $f->declined,
                ])->values(),
            'letters' => ! $full ? [] : SchoolLetter::with('student:id,first_name,last_name')
                ->when(! SisPolicy::seesWholeSchool($user), fn ($q) => $q->where(fn ($w) => $w->whereNull('student_id')->orWhereIn('student_id', SisPolicy::scopeStudents(Student::query(), $user)->select('students.id'))))
                ->orderByDesc('id')->limit(20)->get()->map(fn (SchoolLetter $l) => [
                'id' => $l->id, 'title' => $l->title, 'student' => $l->student?->fullName(), 'issuedOn' => $l->issued_on->toDateString(),
            ])->values(),
            'documents' => ! $full ? [] : DocumentRequest::with('student:id,first_name,last_name')
                ->when(! SisPolicy::seesWholeSchool($user), fn ($q) => $q->whereIn('student_id', SisPolicy::scopeStudents(Student::query(), $user)->select('students.id')))
                ->orderByDesc('id')->limit(30)->get()->map(fn (DocumentRequest $d) => [
                'id' => $d->id, 'title' => $d->title, 'student' => $d->student?->fullName(), 'status' => $d->status,
                'dueOn' => $d->due_on?->toDateString(), 'fileName' => $d->file_name, 'reviewNote' => $d->review_note,
                'fileUrl' => $d->file_path ? '/family-workflows/documents/'.$d->id.'/file' : null,
            ])->values(),
            'audiences' => [
                'campuses' => Campus::orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
                'grades' => Grade::orderBy('sort_order')->get(['id', 'name'])->map(fn ($g) => ['id' => $g->id, 'name' => $g->name])->values(),
                'sections' => $year ? SisSections::forYear($year)->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'grade' => $s->grade?->name])->values() : [],
                'classGroups' => $year ? ClassGroup::where('academic_year_id', $year->id)->orderBy('name')->get(['id', 'name'])->map(fn ($g) => ['id' => $g->id, 'name' => $g->name])->values() : [],
            ],
            'audienceTypes' => ['school', 'campus', 'grade', 'section', 'class_group'],
            'schoolName' => Tenant::school()->name,
        ]);
    }

    public function publishConference(Request $request)
    {
        $this->mustAny(['sis_families.view', 'sis_families.conferences']);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'event_date' => ['required', 'date_format:Y-m-d'],
            'slots' => ['required', 'array', 'min:1', 'max:200'],
            'slots.*.teacher_id' => ['required', 'integer', Rule::exists('school_user', 'user_id')->where('school_id', Tenant::id())],
            'slots.*.starts_at' => ['required', 'date_format:H:i'],
            'slots.*.ends_at' => ['required', 'date_format:H:i', 'after:slots.*.starts_at'],
            'slots.*.room' => ['nullable', 'string', 'max:40'],
        ]);

        try {
            $event = FamilyWorkflows::publishEvent($data['title'], $data['event_date'], $data['slots'], $request->user('web'));
        } catch (\App\Exceptions\NoAccess $e) {
            return back()->withErrors(['slots' => __('sis_families.error_publish_own')]);
        }

        return back()->with('success', __('sis_families.flash_published', ['count' => $event->slots()->count()]));
    }

    public function updateConference(Request $request)
    {
        $this->must('sis_families.edit');
        $event = ConferenceEvent::findOrFail($request->route('event'));
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'event_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);
        try {
            FamilyWorkflows::updateEvent($event, $data, $request->user('web'));
        } catch (SisRuleException $e) {
            return back()->withErrors(['event' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_families.flash_event_updated'));
    }

    public function cancelConference(Request $request)
    {
        $this->must('sis_families.edit');
        $event = ConferenceEvent::findOrFail($request->route('event'));
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        try {
            FamilyWorkflows::cancelEvent($event, $data['reason'], $request->user('web'));
        } catch (SisRuleException $e) {
            return back()->withErrors(['event' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_families.flash_event_cancelled'));
    }

    public function destroySlot(Request $request)
    {
        $this->mustAny(['sis_families.view', 'sis_families.conferences']);
        $slot = ConferenceSlot::findOrFail($request->route('slot'));
        $user = $request->user('web');
        if (! $user->can('sis_families.edit') && (int) $slot->teacher_id !== $user->id) {
            throw new \App\Exceptions\NoAccess('sis_families.edit');
        }
        if ($slot->booked_at !== null) {
            return back()->withErrors(['event' => __('sis_families.error_slot_booked')]);
        }
        $slot->delete();

        return back()->with('success', __('sis_families.flash_slot_deleted'));
    }

    public function storeConsent(Request $request)
    {
        $this->must('sis_families.edit');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body_en' => ['required', 'string', 'max:5000'],
            'body_ar' => ['nullable', 'string', 'max:5000'],
            'audience_type' => ['required', Rule::in(['school', 'campus', 'grade', 'section', 'class_group'])],
            'audience_ids' => ['array', 'max:500'],
            'audience_ids.*' => ['integer'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if ($data['audience_type'] !== 'school' && empty($data['audience_ids'])) {
            return back()->withErrors(['audience_ids' => __('sis_notices.error_audience_empty')]);
        }
        $form = FamilyWorkflows::createConsent($data, $request->user('web'));

        return back()->with('success', __('sis_families.flash_consent', ['count' => $form->responses()->count()]));
    }

    public function chaseConsent(Request $request)
    {
        $this->must('sis_families.edit');
        $form = ConsentForm::findOrFail($request->route('form'));
        $sent = FamilyWorkflows::chase($form);

        return back()->with('success', __('sis_families.flash_chased', ['count' => $sent]));
    }

    public function storeLetter(Request $request)
    {
        $this->must('sis_families.edit');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body_en' => ['required', 'string', 'max:5000'],
            'body_ar' => ['nullable', 'string', 'max:5000'],
            'audience_type' => ['required', Rule::in(['school', 'campus', 'grade', 'section', 'class_group'])],
            'audience_ids' => ['array', 'max:500'],
            'audience_ids.*' => ['integer'],
            'issued_on' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if ($data['audience_type'] !== 'school' && empty($data['audience_ids'])) {
            return back()->withErrors(['audience_ids' => __('sis_notices.error_audience_empty')]);
        }
        $count = FamilyWorkflows::issueLetter($data, $request->user('web'));

        return back()->with('success', __('sis_families.flash_letters', ['count' => $count]));
    }

    public function letterPdf(Request $request)
    {
        $this->must('sis_families.view');
        $letter = SchoolLetter::with('student')->findOrFail($request->route('letter'));
        if ($letter->student && ! SisPolicy::canSeeStudent($request->user('web'), $letter->student)) {
            abort(404);
        }

        return response(FamilyWorkflows::letterPdf($letter), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="letter-'.$letter->id.'.pdf"',
        ]);
    }

    public function documentFile(Request $request)
    {
        $this->must('sis_families.view');
        $d = $this->documentFor($request);
        abort_unless($d->file_path && Storage::disk('local')->exists($d->file_path), 404);
        $type = match (strtolower(pathinfo($d->file_path, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => null,
        };
        abort_unless($type !== null, 404);

        return Storage::disk('local')->response($d->file_path, $d->file_name, ['Content-Type' => $type, 'X-Content-Type-Options' => 'nosniff'], 'inline');
    }

    public function reviewDocument(Request $request)
    {
        $this->must('sis_families.edit');
        $d = $this->documentFor($request);
        $data = $request->validate([
            'decision' => ['required', 'in:accept,reject'],
            'reason' => ['nullable', 'required_if:decision,reject', 'string', 'max:300'],
        ]);
        try {
            FamilyWorkflows::reviewDocument($d, $data['decision'] === 'accept', $data['reason'] ?? null, $request->user('web'));
        } catch (SisRuleException $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_families.flash_reviewed'));
    }

    private function documentFor(Request $request): DocumentRequest
    {
        $d = DocumentRequest::with('student')->findOrFail($request->route('document'));
        abort_unless($d->student && SisPolicy::canSeeStudent($request->user('web'), $d->student), 404);

        return $d;
    }

    public function requestDocument(Request $request)
    {
        $this->must('sis_families.edit');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'audience_type' => ['required', Rule::in(['school', 'campus', 'grade', 'section', 'class_group'])],
            'audience_ids' => ['array', 'max:500'],
            'audience_ids.*' => ['integer'],
        ]);
        if ($data['audience_type'] !== 'school' && empty($data['audience_ids'])) {
            return back()->withErrors(['audience_ids' => __('sis_notices.error_audience_empty')]);
        }
        $count = FamilyWorkflows::requestDocument($data, $request->user('web'));

        return back()->with('success', __('sis_families.flash_documents', ['count' => $count]));
    }
}
