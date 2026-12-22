<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Services\AdmissionStages;
use App\Models\Campus;
use App\Models\Inquiry;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\SeatCapacity;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $school = Tenant::school();
        $sinceMonth = now()->startOfMonth();

        $kpis = [
            'inquiries_month' => Inquiry::where('created_at', '>=', $sinceMonth)->count(),
            'applications' => Application::count(),
            'enrolled' => Application::where('stage', 'Enrolled')->count(),
            'offers_out' => Application::where('stage', 'Offer Sent')->count(),
            'collected' => (int) \App\Models\Payment::where('status', 'Succeeded')->sum('amount_minor'),
            'conversion' => Application::count() ? round(Application::where('stage', 'Enrolled')->count() / Application::count() * 100) : 0,
        ];
        $kpis['collected_display'] = $school ? $school->formatMoney($kpis['collected']) : null;

        $funnel = collect(AdmissionStages::columnKeys())->map(fn ($s) => [
            'stage' => $s,
            'count' => Application::where('stage', $s)->count(),
        ])->values();

        $sources = Inquiry::select('source', DB::raw('count(*) as total'))->groupBy('source')
            ->orderByDesc('total')->get()->map(fn ($r) => ['source' => $r->source, 'total' => $r->total]);

        $seats = SeatCapacity::with(['campus', 'grade'])->get()->map(fn ($c) => [
            'campus' => $c->campus->name,
            'grade' => $c->grade->name,
            'max' => $c->max_seats,
            'available' => $c->availableSeats(),
            'pct' => $c->max_seats ? round(($c->max_seats - $c->availableSeats()) / $c->max_seats * 100) : 0,
        ]);

        // Roles are per school. With no school in context (a super admin's page) there is no staff list.
        $staff = (Tenant::id() === null ? collect() : User::whereHas('schools', fn ($q) => $q->where('schools.id', Tenant::id()))
            ->role(['Admissions officer', 'Admissions manager'])->get())
            ->map(fn ($u) => [
                'name' => $u->name,
                'inquiries' => Inquiry::where('assignee_id', $u->id)->count(),
                'enrolled' => Application::where('assignee_id', $u->id)->where('stage', 'Enrolled')->count(),
            ]);

        $recent = Inquiry::with('campus')->latest()->limit(6)->get()->map(fn ($i) => [
            'id' => $i->id, 'ref' => $i->ref_no, 'parent' => $i->parent_name, 'child' => $i->child_name,
            'source' => $i->source, 'status' => $i->status, 'score' => $i->score, 'campus' => $i->campus?->name,
        ]);

        return Inertia::render('Dashboard', [
            'schoolName' => $school?->name,
            'kpis' => $kpis,
            'funnel' => $funnel,
            'sources' => $sources,
            'seats' => $seats,
            'staff' => $staff,
            'recent' => $recent,
            'unread' => Message::where('direction', 'in')->where('status', 'Sent')->count(),
            'setup' => $this->setupStatus($school),
        ]);
    }

    private function setupStatus($school): array
    {
        $done = $school?->setting('setup', []) ?? [];

        return collect(['profile', 'campuses', 'grades', 'staff', 'integrations', 'forms'])->map(fn ($k) => [
            'key' => $k,
            'done' => (bool) ($done[$k] ?? false),
            'skipped' => (bool) ($done[$k.'_skipped'] ?? false),
        ])->all();
    }
}
