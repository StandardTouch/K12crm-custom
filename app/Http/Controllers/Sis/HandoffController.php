<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\AuditLog;
use App\Models\Sis\Handoff;
use App\Models\Sis\ReconciliationItem;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\Handoffs;
use App\Services\Sis\SisRuleException;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** Admissions handoff queue and the reconciliation screen (SIS-04, SIS-21). Registrars only. */
class HandoffController extends Controller
{
    /** Tab key => statuses shown on that tab. */
    private const TABS = [
        'waiting' => ['waiting', 'approved'],
        'review' => ['review'],
        'done' => ['done'],
        'failed' => ['failed'],
    ];

    public function index(Request $request)
    {
        $this->must('sis_handoff.view');
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'waiting';
        $q = trim((string) $request->query('q', ''));

        $counts = collect(self::TABS)->map(fn (array $statuses) => Handoff::whereIn('status', $statuses)->count());

        $rows = Handoff::with([
            'application.student:id,first_name,last_name,first_name_ar,last_name_ar,date_of_birth',
            'application.family:id,name,primary_phone',
            'application.grade:id,name',
            'application.campus:id,name',
            'student:id,student_no',
            'items',
        ])
            ->whereIn('status', self::TABS[$tab])
            ->when($q !== '', fn ($b) => $b->whereHas('application', fn ($a) => $a->where('ref_no', 'like', "%{$q}%")
                ->orWhereHas('student', fn ($s) => $s->where('first_name', 'like', "%{$q}%")->orWhere('last_name', 'like', "%{$q}%"))))
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString();

        $logs = AuditLog::where('subject_type', Handoff::class)->whereIn('subject_id', $rows->getCollection()->pluck('id'))
            ->whereIn('action', ['handoff.status', 'handoff.hold', 'handoff.approve'])->orderByDesc('id')->get()->groupBy('subject_id');
        $names = User::whereIn('id', $logs->flatten()->pluck('user_id')->filter()->unique())->pluck('name', 'id');

        return Inertia::render('Sis/Handoffs/Index', [
            'tab' => $tab,
            'counts' => $counts,
            'filters' => ['q' => $q],
            'handoffs' => $rows->through(fn (Handoff $h) => $this->row($h, $logs->get($h->id, collect()), $names)),
            'autoApprove' => (bool) Tenant::school()?->setting('sis.handoff.auto_approve', false),
            'canApprove' => (bool) auth('web')->user()?->can('sis_handoff.approve'),
            'canSetup' => (bool) auth('web')->user()?->can('sis_setup.view'),
        ]);
    }

    public function review(Request $request)
    {
        $this->must('sis_handoff.view');
        $item = ReconciliationItem::with(['handoff.application.student', 'handoff.application.family', 'handoff.application.grade', 'handoff.application.campus', 'resolver:id,name'])
            ->findOrFail($request->route('item'));
        $app = $item->handoff->application;
        $student = $app->student;

        $candidates = collect($item->candidates ?? [])
            ->filter(fn ($c) => isset($c['student_id']))
            ->map(function (array $c) use ($app, $student) {
                $other = Student::with(['family:id,name', 'enrollments' => fn ($e) => $e->where('status', 'active')->with('grade:id,name')->limit(1)])
                    ->find($c['student_id']);
                if (! $other) {
                    return null;
                }

                return [
                    'studentId' => $other->id,
                    'studentNo' => $other->student_no,
                    'name' => $other->fullName(),
                    'nameAr' => trim(($other->first_name_ar ?? '').' '.($other->last_name_ar ?? '')) ?: null,
                    'dob' => $other->date_of_birth?->toDateString(),
                    'idMasked' => $this->mask($other->national_id),
                    'familyName' => $other->family?->name,
                    'status' => $other->sis_status,
                    'gradeName' => $other->enrollments->first()?->grade?->name,
                    'isSibling' => $other->family_id === $app->family_id,
                    'fieldMatch' => [
                        'name' => $this->same($student->fullName(), $other->fullName()),
                        'dob' => $this->same($student->date_of_birth?->toDateString(), $other->date_of_birth?->toDateString()),
                        'id' => $this->same($student->national_id, $other->national_id),
                        'family' => $other->family_id === $app->family_id ? 'same' : 'different',
                    ],
                ];
            })
            ->filter()
            ->values();

        return Inertia::render('Sis/Handoffs/Reconcile', [
            'item' => [
                'id' => $item->id,
                'handoffId' => $item->handoff_id,
                'kind' => $item->kind,
                'status' => $item->status,
                'resolution' => $item->resolution,
                'resolvedBy' => $item->resolver?->name,
                'resolvedAt' => $item->resolved_at?->toDateTimeString(),
                'note' => $item->note,
                'missing' => $item->kind === 'missing_field' ? ($item->candidates['missing'] ?? []) : [],
            ],
            'incoming' => [
                'name' => $student->fullName(),
                'nameAr' => trim(($student->first_name_ar ?? '').' '.($student->last_name_ar ?? '')) ?: null,
                'dob' => $student->date_of_birth?->toDateString(),
                'gender' => $student->gender,
                'idMasked' => $this->mask($student->national_id),
                'familyName' => $app->family->name,
                'gradeName' => $app->grade->name,
                'campusName' => $app->campus->name,
                'applicationRef' => $app->ref_no,
            ],
            'candidates' => $candidates,
            'canApprove' => (bool) auth('web')->user()?->can('sis_handoff.approve'),
        ]);
    }

    public function approve(Request $request)
    {
        $this->must('sis_handoff.approve');
        $handoff = Handoff::findOrFail($request->route('handoff'));
        $handoff = Handoffs::approve($handoff, auth('web')->user());

        return $this->outcome($handoff);
    }

    public function retry(Request $request)
    {
        $this->must('sis_handoff.approve');
        $handoff = Handoff::findOrFail($request->route('handoff'));
        if ($handoff->status !== 'failed') {
            return back()->with('error', __('sis_handoff.error_not_failed'));
        }

        return $this->outcome(Handoffs::approve($handoff, auth('web')->user()));
    }

    public function bulkApprove(Request $request)
    {
        $this->must('sis_handoff.approve');
        $ids = $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer']])['ids'];

        $done = 0;
        $review = 0;
        $failed = 0;
        Handoff::whereIn('id', $ids)->whereIn('status', ['waiting', 'approved'])->orderBy('id')->get()
            ->each(function (Handoff $h) use (&$done, &$review, &$failed) {
                $result = Handoffs::approve($h, auth('web')->user());
                match ($result->status) {
                    'done' => $done++,
                    'review' => $review++,
                    default => $failed++,
                };
            });

        return back()->with('success', __('sis_handoff.flash_bulk', ['done' => $done, 'review' => $review, 'failed' => $failed]));
    }

    public function queueExisting()
    {
        $this->must('sis_handoff.approve');
        $count = Handoffs::queueExisting();

        return back()->with('success', __('sis_handoff.flash_queued', ['count' => $count]));
    }

    public function link(Request $request)
    {
        $this->must('sis_handoff.approve');
        $data = $request->validate(['student_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:500']]);

        return $this->resolve($request, 'link', (int) $data['student_id'], $data['note'] ?? null);
    }

    public function createNew(Request $request)
    {
        $this->must('sis_handoff.approve');
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], ['note.required' => __('sis_handoff.error_reason_required')]);

        return $this->resolve($request, 'create_new', null, $data['note']);
    }

    public function hold(Request $request)
    {
        $this->must('sis_handoff.approve');
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return $this->resolve($request, 'hold', null, $data['note'] ?? null);
    }

    private function resolve(Request $request, string $action, ?int $studentId, ?string $note)
    {
        $item = ReconciliationItem::findOrFail($request->route('item'));
        try {
            $handoff = Handoffs::resolve($item, $action, $studentId, auth('web')->user(), $note);
        } catch (SisRuleException $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        if ($action === 'hold') {
            return back()->with('success', __('sis_handoff.flash_held'));
        }

        return $this->outcome($handoff);
    }

    /** Sends the user back with a message that matches what the handoff ended up as. */
    private function outcome(Handoff $handoff)
    {
        return match ($handoff->status) {
            'done' => redirect()->route('sis.handoff.index', ['tab' => 'done'])->with('success', __('sis_handoff.flash_done')),
            'review' => redirect()->route('sis.handoff.index', ['tab' => 'review'])->with('success', __('sis_handoff.flash_review')),
            default => redirect()->route('sis.handoff.index', ['tab' => 'failed'])->with('error', __('sis_handoff.flash_failed_short')),
        };
    }

    private function row(Handoff $h, $logs, $names): array
    {
        $app = $h->application;
        $student = $app->student;
        $openItem = $h->items->firstWhere('status', 'open');

        return [
            'id' => $h->id,
            'status' => $h->status,
            'applicationId' => $app->id,
            'applicationRef' => $app->ref_no,
            'childName' => $student->fullName(),
            'childNameAr' => trim(($student->first_name_ar ?? '').' '.($student->last_name_ar ?? '')) ?: null,
            'guardianName' => $app->family->name,
            'guardianPhone' => $app->family->primary_phone,
            'gradeName' => $app->grade->name,
            'campusName' => $app->campus->name,
            'studentId' => $h->student_id,
            'studentNo' => $h->student?->student_no,
            'reviewId' => $openItem?->id,
            'reviewKind' => $openItem?->kind,
            'lastError' => $h->error,
            'attempts' => $h->attempts,
            'errorCode' => $h->error_code,
            // The error text stays on the row once, so history does not repeat it.
            'history' => $logs->take(5)->map(fn (AuditLog $l) => [
                'at' => $l->created_at?->toDateTimeString(),
                'by' => $l->user_id ? ($names[$l->user_id] ?? null) : null,
                'action' => $l->action,
                'from' => $l->before['status'] ?? null,
                'to' => $l->after['status'] ?? null,
                'kind' => $l->after['kind'] ?? null,
                'note' => $l->after['note'] ?? null,
            ])->values(),
        ];
    }

    private function mask(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        return '…'.Str::substr($value, -4);
    }

    /** same / different / missing, as the reconciliation screen shows it. */
    private function same(?string $a, ?string $b): string
    {
        if (blank($a) || blank($b)) {
            return 'missing';
        }
        $norm = fn (string $v) => Str::lower(preg_replace('/\s+/', '', $v));

        return $norm($a) === $norm($b) ? 'same' : 'different';
    }
}
