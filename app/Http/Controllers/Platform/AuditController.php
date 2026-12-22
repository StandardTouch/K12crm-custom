<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\PlatformAuditLog;
use App\Models\School;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Platform audit log with filters, and CSV export. Super admin only (EnsureSuperAdmin). */
class AuditController extends Controller
{
    private const ACTIONS = ['support.enter', 'support.exit', 'school.create', 'school.delete', 'sis.on', 'sis.off', 'sis.demo_load', 'crm.on', 'crm.off', 'plan.set', 'support.write', 'support.expire', 'user.delete', 'group.create', 'group.update', 'group.delete', 'group.admin_add', 'group.admin_remove', 'school.update', 'school.suspend', 'school.reactivate', 'school.demo_on', 'school.demo_off'];

    public function index(Request $request)
    {
        $rows = $this->filtered($request)->latest('id')->paginate(50)->withQueryString();

        return Inertia::render('Platform/Audit', [
            'filters' => $this->filters($request),
            'schools' => School::withoutGlobalScopes()->orderBy('name')->get(['id', 'name'])->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
            'actors' => User::where('is_super_admin', true)->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'actions' => collect(self::ACTIONS)->map(fn ($a) => ['key' => $a, 'label' => trans('platform.action')[$a] ?? $a])->values(),
            'rows' => $rows->through(fn (PlatformAuditLog $a) => [
                'at' => $a->created_at?->format('Y-m-d H:i'),
                'actor' => $a->actor?->name,
                'action' => trans('platform.action')[$a->action] ?? $a->action,
                'action_key' => $a->action,
                'school' => $a->school?->name ?? (($a->details ?? [])['name'] ?? '-'),
                'ip' => $a->ip,
            ]),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request)->latest('id');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['when', 'actor', 'action', 'school', 'ip', 'details']);
            $query->with(['actor:id,name', 'school:id,name'])->chunkById(500, function ($chunk) use ($out) {
                foreach ($chunk as $a) {
                    fputcsv($out, [
                        $a->created_at?->format('Y-m-d H:i:s'),
                        $a->actor?->name,
                        $a->action,
                        $a->school?->name ?? (($a->details ?? [])['name'] ?? ''),
                        $a->ip,
                        json_encode($a->details ?? [], JSON_UNESCAPED_UNICODE),
                    ]);
                }
            });
            fclose($out);
        }, 'platform-audit-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'school_id' => 'nullable|integer',
            'actor_id' => 'nullable|integer',
            'action' => ['nullable', 'string', 'in:'.implode(',', self::ACTIONS)],
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
        ]);

        return array_filter($data, fn ($v) => $v !== null && $v !== '');
    }

    private function filtered(Request $request): Builder
    {
        $f = $this->filters($request);

        return PlatformAuditLog::query()
            ->with(['actor:id,name', 'school:id,name'])
            ->when($f['school_id'] ?? null, fn ($q, $v) => $q->where('school_id', $v))
            ->when($f['actor_id'] ?? null, fn ($q, $v) => $q->where('actor_id', $v))
            ->when($f['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<', date('Y-m-d', strtotime($v.' +1 day'))));
    }
}
