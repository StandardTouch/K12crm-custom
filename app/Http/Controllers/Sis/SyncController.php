<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\ApiKey;
use App\Models\Sis\ReconciliationItem;
use App\Models\Sis\SyncEvent;
use App\Services\Sis\ApiKeys;
use App\Services\Sis\OneRoster;
use App\Services\Sis\SisAudit;
use App\Services\Sis\SisExportLog;
use App\Services\Sis\SyncEvents;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Integration page: outbox events and retries, reconciliation items, API keys, retention and the OneRoster export. */
class SyncController extends Controller
{
    private const STATUSES = ['failed', 'pending', 'done'];

    public function index(Request $request)
    {
        $this->must('sis_integrations.view');

        return Inertia::render('Sis/Sync/Index', $this->pageProps($request));
    }

    public function retry(Request $request)
    {
        $this->must('sis_integrations.retry');
        $event = SyncEvent::findOrFail($request->route('event'));
        $event = SyncEvents::retry($event);

        return back()->with($event->status === 'done' ? 'success' : 'error', $event->status === 'done'
            ? __('sis_sync.flash_retried')
            : __('sis_sync.flash_still_failed', ['error' => $event->last_error]));
    }

    public function retryMany(Request $request)
    {
        $this->must('sis_integrations.retry');
        $data = $request->validate(['ids' => ['nullable', 'array', 'max:500'], 'ids.*' => ['integer']]);
        $query = SyncEvent::where('status', 'failed')->orderBy('id');
        if (! empty($data['ids'])) {
            $query->whereIn('id', $data['ids']);
        }

        $done = 0;
        $failed = 0;
        $query->get()->each(function (SyncEvent $event) use (&$done, &$failed) {
            if (SyncEvents::retry($event)->status === 'done') {
                $done++;
            } else {
                $failed++;
            }
        });

        return back()->with('success', __('sis_sync.flash_bulk', ['done' => $done, 'failed' => $failed]));
    }

    public function issueKey(Request $request)
    {
        $this->must('sis_integrations.manage');
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $result = ApiKeys::issue(Tenant::school(), $data['name'], auth('web')->user());

        return Inertia::render('Sis/Sync/Index', $this->pageProps($request, ['newKey' => $result['plain']]));
    }

    public function revokeKey(Request $request)
    {
        $this->must('sis_integrations.manage');
        $key = ApiKey::findOrFail($request->route('key'));
        ApiKeys::revoke($key, auth('web')->user());

        return back()->with('success', __('sis_sync.flash_key_revoked'));
    }

    public function retention(Request $request)
    {
        $this->must('sis_integrations.manage');
        $school = Tenant::school();
        $old = (int) $school->setting('sis.retention_years', 7);
        $data = $request->validate(['years' => ['required', 'integer', 'min:1', 'max:30'], 'confirm_lower' => ['nullable', 'boolean']]);
        $new = (int) $data['years'];
        if ($new < $old && empty($data['confirm_lower'])) {
            return back()->withErrors(['years' => __('sis_sync.error_confirm_lower', ['old' => $old, 'new' => $new])]);
        }
        $settings = $school->settings ?? [];
        data_set($settings, 'sis.retention_years', $new);
        $school->forceFill(['settings' => $settings])->save();
        SisAudit::record('retention.change', $school, ['retention_years' => $old], ['retention_years' => $new]);

        return back()->with('success', __('sis_sync.flash_retention_saved'));
    }

    /** OneRoster 1.2 zip (restricted export: needs sis_registrar.export and a reason). */
    public function oneRoster(Request $request)
    {
        $this->must('sis_registrar.export');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], ['reason.required' => __('sis_sync.error_reason'), 'reason.min' => __('sis_sync.error_reason')]);

        $path = OneRoster::build(Tenant::school());
        SisExportLog::record('oneroster', $data['reason'], 0, ['format' => 'OneRoster 1.2 CSV'], auth('web')->user());

        return response()->download($path, 'oneroster-'.now()->format('Ymd-His').'.zip')->deleteFileAfterSend(true);
    }

    /** @return array<string, mixed> */
    private function pageProps(Request $request, array $extra = []): array
    {
        $status = in_array($request->query('status'), self::STATUSES, true) ? (string) $request->query('status') : '';
        $target = trim((string) $request->query('target', ''));

        $events = SyncEvent::query()
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($target !== '', fn ($q) => $q->where('target', $target))
            ->orderByRaw("FIELD(status, 'failed', 'pending', 'done')")->orderByDesc('id')
            ->paginate(50)->withQueryString();

        $items = ReconciliationItem::with('handoff.application.student:id,first_name,last_name')
            ->orderByRaw("FIELD(status, 'open', 'resolved')")->orderByDesc('id')->limit(100)->get();

        $counts = SyncEvent::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $school = Tenant::school();

        return $extra + [
            'filters' => ['status' => $status, 'target' => $target],
            'counts' => ['failed' => (int) ($counts['failed'] ?? 0), 'pending' => (int) ($counts['pending'] ?? 0), 'done' => (int) ($counts['done'] ?? 0)],
            'events' => [
                'data' => $events->getCollection()->map(fn (SyncEvent $e) => [
                    'id' => $e->id, 'direction' => $e->direction, 'target' => $e->target, 'action' => $e->action,
                    'status' => $e->status, 'attempts' => $e->attempts, 'lastError' => $e->last_error,
                    'key' => $e->idempotency_key, 'updatedAt' => $e->updated_at?->toDateTimeString(),
                ])->values(),
                'links' => $events->linkCollection()->toArray(),
                'meta' => ['current_page' => $events->currentPage(), 'last_page' => $events->lastPage(), 'total' => $events->total()],
            ],
            'reconciliation' => $items->map(fn (ReconciliationItem $i) => [
                'id' => $i->id,
                'kind' => $i->kind,
                'status' => $i->status,
                'student' => $i->handoff?->application?->student?->fullName(),
                'candidates' => count($i->candidates ?? []),
                'resolution' => $i->resolution,
                'note' => $i->note,
            ])->values(),
            'keys' => ApiKey::orderByDesc('id')->limit(20)->get()->map(fn (ApiKey $k) => [
                'id' => $k->id, 'name' => $k->name, 'lastFour' => $k->last_four,
                'lastUsedAt' => $k->last_used_at?->toDateTimeString(), 'revokedAt' => $k->revoked_at?->toDateTimeString(),
            ])->values(),
            'retentionYears' => (int) ($school?->setting('sis.retention_years', 7) ?? 7),
            'targets' => SyncEvent::select('target')->distinct()->orderBy('target')->pluck('target')->values(),
            'can' => [
                'retry' => (bool) auth('web')->user()?->can('sis_integrations.retry'),
                'manage' => (bool) auth('web')->user()?->can('sis_integrations.manage'),
                'export' => (bool) auth('web')->user()?->can('sis_registrar.export'),
            ],
        ];
    }
}
