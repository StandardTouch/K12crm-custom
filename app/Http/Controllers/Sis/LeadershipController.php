<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\Sis\EvidenceItem;
use App\Models\Sis\SavedView;
use App\Models\User;
use App\Services\Sis\Leadership;
use App\Services\Sis\SavedViews;
use App\Services\Sis\SisAudit;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\SisPolicy;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

/** Leadership comparisons, inspection evidence and saved views (SIS-31, SIS-32, SIS-42). */
class LeadershipController extends Controller
{
    public function index(Request $request)
    {
        $this->mustAny(['sis_leadership.view', 'sis_evidence.view']);
        $user = auth('web')->user();
        $tab = in_array($request->query('tab'), ['overview', 'evidence', 'views'], true) ? (string) $request->query('tab') : 'overview';
        $from = Carbon::parse($request->query('from', today()->subDays(30)->toDateString()));
        $to = Carbon::parse($request->query('to', today()->toDateString()));
        $campus = $request->query('campus') ? (int) $request->query('campus') : null;
        $canLeadership = $user->can('sis_leadership.view');

        $props = [
            'tab' => $tab,
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'campus' => $campus],
            'can' => ['leadership' => $canLeadership, 'evidence' => (bool) $user->can('sis_evidence.edit'), 'snapshot' => $canLeadership],
            'comparison' => $tab === 'overview' && $canLeadership ? Leadership::comparison($from, $to, $user) : null,
            'sections' => $tab === 'overview' && $campus && $canLeadership ? Leadership::sections($from, $to, $campus, $user) : null,
            'campuses' => Campus::orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'evidence' => $tab === 'evidence' ? $this->evidence() : null,
            'snapshots' => $tab === 'evidence' ? \App\Models\Sis\LeadershipSnapshot::orderByDesc('id')->limit(10)->get()
                ->map(fn ($s) => ['id' => $s->id, 'takenAt' => $s->taken_at?->toDateTimeString(), 'enrolled' => $s->payload['enrolledTotal'] ?? null])->values() : null,
            'access' => $tab === 'evidence' ? $this->accessList() : null,
            'views' => $tab === 'views' ? SavedViews::visibleTo($user, $request->query('scope', 'students'))->map(fn (SavedView $v) => $this->viewPayload($v, $user))->values() : null,
            'scope' => in_array($request->query('scope'), SavedViews::SCOPES, true) ? $request->query('scope') : 'students',
            'scopes' => SavedViews::SCOPES,
        ];

        return Inertia::render('Sis/Leadership/Index', $props);
    }

    public function snapshot(Request $request)
    {
        $this->must('sis_leadership.view');
        Leadership::snapshot(auth('web')->user());

        return back()->with('success', __('sis_leadership.flash_snapshot'));
    }

    public function storeEvidence(Request $request)
    {
        $this->must('sis_evidence.edit');
        $data = $request->validate([
            'folder' => ['required', 'string', 'max:60'],
            'kind' => ['required', 'in:policy,evidence,deadline,acknowledgement'],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:5000'],
            'approvedOn' => ['nullable', 'date'],
            'approvedBy' => ['nullable', 'string', 'max:120'],
            'dueOn' => ['nullable', 'date'],
            'remindDays' => ['nullable', 'integer', 'min:0', 'max:90'],
        ]);
        EvidenceItem::create([
            'folder' => $data['folder'], 'kind' => $data['kind'], 'title' => $data['title'], 'body' => $data['body'] ?? null,
            'approved_on' => $data['approvedOn'] ?? null, 'approved_by' => $data['approvedBy'] ?? null,
            'due_on' => $data['dueOn'] ?? null, 'remind_days' => $data['remindDays'] ?? 14, 'created_by' => auth('web')->id(),
        ]);

        return back()->with('success', __('sis_leadership.flash_evidence_saved'));
    }

    public function updateEvidence(Request $request)
    {
        $this->must('sis_evidence.edit');
        $item = EvidenceItem::findOrFail($request->route('item'));
        $data = $request->validate([
            'status' => ['nullable', 'in:open,submitted,acknowledged'],
            'acknowledgement' => ['nullable', 'required_if:status,acknowledged', 'string', 'max:2000'],
        ], ['acknowledgement.required_if' => __('sis_leadership.error_ack_needed')]);
        $before = ['status' => $item->status];
        $item->forceFill(array_filter(['status' => $data['status'] ?? null, 'acknowledgement' => $data['acknowledgement'] ?? null], fn ($v) => $v !== null))->save();
        if ($item->wasChanged('status')) {
            SisAudit::record('evidence.status', $item, $before, ['status' => $item->status, 'reason' => $data['acknowledgement'] ?? null], 'ui', auth('web')->user());
        }

        return back()->with('success', __('sis_leadership.flash_evidence_updated'));
    }

    public function storeView(Request $request)
    {
        $this->must('sis.access');
        $data = $request->validate([
            'scope' => ['required', 'in:'.implode(',', SavedViews::SCOPES)],
            'name' => ['required', 'string', 'max:100'],
            'filters' => ['nullable', 'array'],
            'shared' => ['nullable', 'boolean'],
        ]);
        try {
            SavedViews::save(auth('web')->user(), $data['scope'], $data['name'], $data['filters'] ?? [], (bool) ($data['shared'] ?? false));
        } catch (SisRuleException $e) {
            return back()->withErrors(['view' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_leadership.flash_view_saved'));
    }

    public function destroyView(Request $request)
    {
        $this->must('sis.access');
        $view = SavedView::findOrFail($request->route('view'));
        try {
            SavedViews::delete($view, auth('web')->user());
        } catch (SisRuleException $e) {
            return back()->withErrors(['view' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_leadership.flash_view_deleted'));
    }

    private function evidence(): array
    {
        return EvidenceItem::orderBy('folder')->orderBy('id')->get()->map(function (EvidenceItem $i) {
            $days = $i->due_on ? now()->startOfDay()->diffInDays($i->due_on, false) : null;

            return [
                'id' => $i->id, 'folder' => $i->folder, 'kind' => $i->kind, 'title' => $i->title, 'body' => $i->body,
                'approvedOn' => $i->approved_on?->toDateString(), 'approvedBy' => $i->approved_by,
                'dueOn' => $i->due_on?->toDateString(), 'status' => $i->status, 'acknowledgement' => $i->acknowledgement,
                'dueSoon' => $days !== null && $days <= $i->remind_days && $i->status !== 'acknowledged',
            ];
        })->values()->all();
    }

    /** Staff and the permissions their roles give, for the access list in the evidence folder. */
    private function accessList(): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        // Only this school's members. Spatie team mode limits roles to the current school.
        return Tenant::school()->users()->with('roles')->orderBy('users.name')
            ->paginate(50, ['users.id', 'users.name', 'users.email'], 'access_page')->withQueryString()
            ->through(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email,
                'roles' => $u->roles->pluck('name')->values()->all(),
            ]);
    }

    private function viewPayload(SavedView $v, User $user): array
    {
        return [
            'id' => $v->id, 'name' => $v->name, 'scope' => $v->scope, 'filters' => $v->filters ?? [], 'shared' => $v->shared,
            'mine' => $v->user_id === $user->id,
        ];
    }
}
