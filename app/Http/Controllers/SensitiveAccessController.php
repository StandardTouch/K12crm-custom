<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\PlatformAuditLog;
use App\Models\SensitiveAccessLog;
use App\Services\SensitiveAccess;
use App\Support\Tenant;
use Inertia\Inertia;

class SensitiveAccessController extends Controller
{
    /** Shows one sensitive answer, if the user may see it. Every call is logged. */
    public function reveal(Application $application, string $field)
    {
        $this->must(SensitiveAccess::PERMISSION);

        return response()->json(['value' => SensitiveAccess::reveal($application, $field, request()->ip())]);
    }

    /** Settings > Security > Access log: who opened sensitive fields, newest first. */
    public function index()
    {
        $this->must('security.audit');

        $logs = SensitiveAccessLog::where('subject_type', SensitiveAccessLog::SUBJECT_APPLICATION)
            ->with(['user:id,name', 'application:id,ref_no'])
            ->latest('id')->limit(300)->get()
            ->map(fn ($l) => [
                'id' => $l->id,
                'at' => $l->created_at->format('d M Y H:i'),
                'user' => $l->user?->name ?? 'Removed user',
                'application' => $l->application?->ref_no,
                'application_id' => $l->subject_id,
                'field' => $l->field,
                'ip' => $l->ip,
            ]);

        // Standard Touch support visits to this school only. PlatformAuditLog has no school scope, so filter explicitly.
        $support = PlatformAuditLog::with('actor:id,name')
            ->where('school_id', Tenant::id())->where('action', 'like', 'support.%')
            ->latest('id')->limit(200)->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'at' => $a->created_at?->format('d M Y H:i'),
                'user' => $a->actor?->name,
                'action' => trans('platform.action')[$a->action] ?? $a->action,
                'detail' => $a->details['reason'] ?? null,
                'route' => isset($a->details['route']) ? ($a->details['method'] ?? '').' /'.$a->details['route'] : null,
            ]);

        return Inertia::render('Security/AccessLog', ['logs' => $logs, 'support' => $support]);
    }
}
