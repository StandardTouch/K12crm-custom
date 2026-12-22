<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\EducationGroup;
use App\Models\PlatformAuditLog;
use App\Models\School;
use App\Models\StaffInvitation;
use App\Services\TenantHealth;
use Inertia\Inertia;

/** The super admin's home: platform totals only, no school records. Super admin only (EnsureSuperAdmin). */
class HomeController extends Controller
{
    public function __invoke()
    {
        $schools = School::orderBy('name')->get();

        $attention = TenantHealth::forSchools()
            ->filter(fn (array $row) => $row['status'] !== 'ok')
            ->values()->take(10);

        // Platform area: invites across schools are read on purpose. A school's oldest invite is its first administrator's.
        $firstIds = StaffInvitation::withoutGlobalScope('school')->selectRaw('MIN(id)')->groupBy('school_id');
        $invites = StaffInvitation::withoutGlobalScope('school')->whereIn('id', $firstIds)->latest('id')->get()
            ->filter(fn (StaffInvitation $i) => in_array($i->status(), ['pending', 'expired'], true))
            ->map(fn (StaffInvitation $i) => [
                'school_id' => $i->school_id, 'school' => $schools->firstWhere('id', $i->school_id)?->name,
                'email' => $i->email, 'status' => $i->status(),
            ])->values();

        $audit = PlatformAuditLog::with(['actor:id,name', 'school:id,name'])->latest('id')->limit(10)->get()->map(fn (PlatformAuditLog $a) => [
            'at' => $a->created_at?->format('Y-m-d H:i'),
            'actor' => $a->actor?->name,
            'action' => trans('platform.action')[$a->action] ?? $a->action,
            'school' => $a->school?->name ?? (($a->details ?? [])['name'] ?? '-'),
        ]);

        return Inertia::render('Platform/Home', [
            'counts' => [
                'groups' => EducationGroup::count(),
                'schools' => $schools->count(),
                'active' => $schools->whereNull('suspended_at')->count(),
                'suspended' => $schools->whereNotNull('suspended_at')->count(),
                'demo' => $schools->where('is_demo', true)->count(),
            ],
            'attention' => $attention,
            'invites' => $invites,
            'audit' => $audit,
        ]);
    }
}
