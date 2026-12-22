<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\Notice;
use App\Models\Sis\NoticeDelivery;
use App\Models\Sis\StaffAssignment;
use App\Models\Student;
use App\Services\Sis\Notices;
use App\Services\Sis\Sis;
use App\Services\Sis\SisAudit;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\SisSections;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Notices by audience: compose, approve, delivery history, and the alert settings. */
class NoticeController extends Controller
{
    public function index(Request $request)
    {
        $this->must('sis_notices.view');
        Sis::assertEnabled();
        $user = $request->user('web');
        $school = Tenant::school();
        $year = Sis::currentYear();

        $notices = Notice::with('creator:id,name')->withCount('deliveries')->orderByDesc('id')->limit(50)->get();
        $from = $request->query('from') ? Notice::find($request->query('from')) : null;

        // Without send_wide the pickers offer only the user's own sections, class groups and students.
        $wide = $user->can('sis_notices.send_wide');
        $assigned = fn (string $column) => StaffAssignment::where('user_id', $user->id)->onDate(Carbon::today()->toDateString())
            ->whereNotNull($column)->pluck($column);
        $sections = $year ? SisSections::forYear($year) : collect();
        if (! $wide) {
            $sections = $sections->whereIn('id', $assigned('section_id')->all());
        }
        $classGroups = $year
            ? ClassGroup::where('academic_year_id', $year->id)->when(! $wide, fn ($q) => $q->whereIn('id', $assigned('class_group_id')))
                ->orderBy('name')->get(['id', 'name'])
            : collect();
        $students = $wide ? Student::query() : SisPolicy::scopeStudents(Student::query(), $user);

        return Inertia::render('Sis/Notices/Index', [
            'notices' => $notices->map(fn (Notice $n) => $this->row($n))->values(),
            'waiting' => $notices->where('status', 'pending_approval')->where('created_by', '!=', $user->id)->values()
                ->map(fn (Notice $n) => $this->row($n))->values(),
            'draft' => $from ? [
                'title' => $from->title, 'body_en' => $from->body_en, 'body_ar' => $from->body_ar,
                'audience_type' => $from->audience_type, 'audience_ids' => $from->audience_ids ?? [],
                'recipients' => $from->recipients ?? ['guardians'], 'channels' => $from->channels ?? ['portal'],
            ] : null,
            'audiences' => [
                'campuses' => Campus::orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
                'grades' => Grade::orderBy('sort_order')->get(['id', 'name'])->map(fn ($g) => ['id' => $g->id, 'name' => $g->name])->values(),
                'sections' => $sections->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'grade' => $s->grade?->name])->values(),
                'classGroups' => $classGroups->map(fn ($g) => ['id' => $g->id, 'name' => $g->name])->values(),
                'students' => $students->orderBy('first_name')->limit(300)->get(['id', 'first_name', 'last_name', 'student_no'])
                    ->map(fn (Student $s) => ['id' => $s->id, 'name' => $s->fullName(), 'studentNo' => $s->student_no])->values(),
            ],
            'settings' => [
                'requireApproval' => Notices::requiresApproval(),
                'absenceOn' => (bool) $school->setting('sis.alerts.absence.enabled', false),
                'absenceTime' => (string) $school->setting('sis.alerts.absence.time', '10:00'),
                'lateOn' => (bool) $school->setting('sis.alerts.late.enabled', false),
            ],
            'canSend' => (bool) $user->can('sis_notices.send'),
            'canSendWide' => $wide,
            'canEditSettings' => (bool) $user->can('sis_setup.edit'),
            'audienceTypes' => Notice::AUDIENCES,
            'recipientTypes' => Notice::RECIPIENTS,
            'channelTypes' => Notice::CHANNELS,
        ]);
    }

    public function store(Request $request)
    {
        $this->must('sis_notices.view');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body_en' => ['required', 'string', 'max:5000'],
            'body_ar' => ['nullable', 'string', 'max:5000'],
            'audience_type' => ['required', Rule::in(Notice::AUDIENCES)],
            'audience_ids' => ['array', 'max:500'],
            'audience_ids.*' => ['integer'],
            'recipients' => ['required', 'array', 'min:1'],
            'recipients.*' => [Rule::in(Notice::RECIPIENTS)],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => [Rule::in(Notice::CHANNELS)],
            'scheduled_for' => ['nullable', 'date', 'after:now'],
            'save_as' => ['required', Rule::in(['draft', 'send'])],
        ]);

        if ($data['audience_type'] !== 'school' && empty($data['audience_ids'])) {
            return back()->withErrors(['audience_ids' => __('sis_notices.error_audience_empty')]);
        }

        try {
            $notice = Notices::create($data, $request->user('web'));
        } catch (SisRuleException $e) {
            return back()->withErrors(['title' => $e->getMessage()]);
        }

        $message = match ($notice->status) {
            'sent' => __('sis_notices.flash_sent', ['count' => $notice->deliveries()->count()]),
            'scheduled' => __('sis_notices.flash_scheduled'),
            'pending_approval' => __('sis_notices.flash_waiting'),
            default => __('sis_notices.flash_draft'),
        };

        return back()->with('success', $message);
    }

    public function show(Request $request)
    {
        $this->must('sis_notices.view');
        $notice = Notice::with('creator:id,name', 'approver:id,name')->findOrFail($request->route('notice'));
        $byChannel = NoticeDelivery::where('notice_id', $notice->id)->selectRaw('channel, status, count(*) as n')
            ->groupBy('channel', 'status')->get()
            ->map(fn ($r) => ['channel' => $r->channel, 'status' => $r->status, 'count' => (int) $r->n])->values();
        $recent = NoticeDelivery::with(['guardian:id,name', 'student:id,first_name,last_name'])
            ->where('notice_id', $notice->id)->orderByDesc('id')->limit(100)->get()
            ->map(fn (NoticeDelivery $d) => [
                'id' => $d->id, 'channel' => $d->channel, 'status' => $d->status, 'to' => $d->guardian?->name ?? $d->user?->name,
                'student' => $d->student?->fullName(), 'error' => $d->error, 'readAt' => $d->read_at?->format('d M H:i'),
                'at' => $d->created_at?->format('d M H:i'),
            ])->values();

        return Inertia::render('Sis/Notices/Show', [
            'notice' => $this->row($notice) + [
                'bodyEn' => $notice->body_en, 'bodyAr' => $notice->body_ar, 'approvedBy' => $notice->approver?->name,
                'audienceIds' => $notice->audience_ids ?? [],
            ],
            'byChannel' => $byChannel,
            'recent' => $recent,
        ]);
    }

    public function approve(Request $request)
    {
        $this->must('sis_notices.send');
        $notice = Notice::findOrFail($request->route('notice'));
        try {
            Notices::approve($notice, $request->user('web'));
        } catch (SisRuleException $e) {
            return back()->withErrors(['approve' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_notices.flash_approved'));
    }

    public function settings(Request $request)
    {
        $this->must('sis_setup.edit');
        $data = $request->validate([
            'requireApproval' => ['boolean'],
            'absenceOn' => ['boolean'],
            'absenceTime' => ['required', 'date_format:H:i'],
            'lateOn' => ['boolean'],
        ]);
        $school = Tenant::school();
        $before = [
            'require_approval' => (bool) $school->setting('sis.notices.require_approval', false),
            'absence' => (bool) $school->setting('sis.alerts.absence.enabled', false),
            'late' => (bool) $school->setting('sis.alerts.late.enabled', false),
        ];
        $settings = $school->settings ?? [];
        data_set($settings, 'sis.notices.require_approval', (bool) ($data['requireApproval'] ?? false));
        data_set($settings, 'sis.alerts.absence.enabled', (bool) ($data['absenceOn'] ?? false));
        data_set($settings, 'sis.alerts.absence.time', $data['absenceTime']);
        data_set($settings, 'sis.alerts.late.enabled', (bool) ($data['lateOn'] ?? false));
        $school->forceFill(['settings' => $settings])->save();
        SisAudit::record('notice_settings.update', $school, $before, [
            'require_approval' => (bool) $data['requireApproval'], 'absence' => (bool) $data['absenceOn'], 'late' => (bool) $data['lateOn'],
        ], 'ui');

        return back()->with('success', __('sis_notices.flash_settings'));
    }

    private function row(Notice $n): array
    {
        return [
            'id' => $n->id,
            'title' => $n->title,
            'status' => $n->status,
            'audienceType' => $n->audience_type,
            'audienceCount' => is_array($n->audience_ids) ? count($n->audience_ids) : 0,
            'recipients' => $n->recipients ?? [],
            'channels' => $n->channels ?? [],
            'createdBy' => $n->creator?->name,
            'createdById' => $n->created_by,
            'scheduledFor' => $n->scheduled_for?->format('d M Y H:i'),
            'sentAt' => $n->sent_at?->format('d M Y H:i'),
            'deliveries' => (int) ($n->deliveries_count ?? $n->deliveries()->count()),
        ];
    }
}
