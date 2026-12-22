<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Services\AdmissionStages;
use App\Services\GoLive;
use App\Services\Sis\Sis;
use App\Services\SupportMode;
use Illuminate\Http\Request;
use App\Models\Campus;
use App\Models\Inquiry;
use App\Models\Message;
use App\Models\Payment;
use App\Models\SeatCapacity;
use App\Models\User;
use App\Support\RoleHome;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user('web');
        // The super admin's home is the platform. A school dashboard opens only after entering that school.
        if ($user->is_super_admin && ! $request->route('school') && ! SupportMode::active($request)) {
            return redirect('/platform');
        }
        $school = Tenant::school();

        // Each role lands on its own home. Group and school admins can still open this page with ?admissions=1.
        $home = RoleHome::path($user, $school);
        if ($home === RoleHome::NONE) {
            return Inertia::render('Home/NoHome', ['isStudent' => $user->hasRole('Student')]);
        }
        if ($home !== null && ! ($request->boolean('admissions') && $user->can('inquiries.view'))) {
            return redirect(($request->route('school') ? '/s/'.$school->slug : '').$home);
        }

        // Staff without admissions rights (teachers, care roles, forms designers) get a short welcome page.
        // No admissions figure or family name is queried for them.
        $admissions = $user->can('inquiries.view') || $user->can('applications.view');
        if (! $admissions) {
            return Inertia::render('Dashboard/Welcome', [
                'schoolName' => $school?->name,
                'userName' => $user->name,
                'sisHref' => ($school && Sis::enabled($school) && $user->can('sis.access')) ? '/sis' : null,
            ]);
        }


        $sinceMonth = now()->startOfMonth();

        $kpis = [
            'inquiries_month' => Inquiry::where('created_at', '>=', $sinceMonth)->count(),
            'applications' => Application::count(),
            'enrolled' => Application::where('stage', 'Enrolled')->count(),
            'offers_out' => Application::where('stage', 'Offer Sent')->count(),
            'collected' => $user->can('invoices.view') ? (int) Payment::where('status', 'Succeeded')->sum('amount_minor') : null,
            'conversion' => Application::count() ? round(Application::where('stage', 'Enrolled')->count() / Application::count() * 100) : 0,
        ];
        $kpis['collected_display'] = $school && $kpis['collected'] !== null ? $school->formatMoney($kpis['collected']) : null;

        $funnel = collect(AdmissionStages::columnKeys())->map(fn ($s) => [
            'stage' => $s,
            'count' => Application::where('stage', $s)->count(),
        ])->values();

        $sources = $user->can('inquiries.view')
            ? Inquiry::select('source', DB::raw('count(*) as total'))->groupBy('source')
                ->orderByDesc('total')->get()->map(fn ($r) => ['source' => $r->source, 'total' => $r->total])
            : collect();

        $seats = SeatCapacity::with(['campus', 'grade'])->get()->map(fn ($c) => [
            'campus' => $c->campus->name,
            'grade' => $c->grade->name,
            'max' => $c->max_seats,
            'available' => $c->availableSeats(),
            'pct' => $c->max_seats ? round(($c->max_seats - $c->availableSeats()) / $c->max_seats * 100) : 0,
        ]);

        // Roles are per school. With no school in context (a super admin's page) there is no staff list.
        $staff = (Tenant::id() === null || ! $user->can('reports.staff.view') ? collect() : User::whereHas('schools', fn ($q) => $q->where('schools.id', Tenant::id()))
            ->role(['Admissions officer', 'Admissions manager'])->get())
            ->map(fn ($u) => [
                'name' => $u->name,
                'inquiries' => Inquiry::where('assignee_id', $u->id)->count(),
                'enrolled' => Application::where('assignee_id', $u->id)->where('stage', 'Enrolled')->count(),
            ]);

        $recent = ! $user->can('inquiries.view') ? collect() : Inquiry::with('campus')->latest()->limit(6)->get()->map(fn ($i) => [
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
            'unread' => $user->can('inbox.view') ? Message::where('direction', 'in')->where('status', 'Sent')->count() : null,
            'setup' => $school ? collect(GoLive::checks($school))->reject(fn ($c) => $c['done'])->values()->all() : [],
        ]);
    }
}
