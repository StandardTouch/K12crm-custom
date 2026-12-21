<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Services\Integrations\Catalogue;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Integrations hub: the school's view (its own connectors) and the super admin's view (every school). */
class IntegrationsController extends Controller
{
    public function index()
    {
        $this->must('settings.view');
        $school = Tenant::school();

        return Inertia::render('Settings/Integrations', [
            'school' => ['id' => $school->id, 'name' => $school->name],
            'groups' => $this->groups(Catalogue::forSchool($school)),
            'legend' => $this->legend(),
        ]);
    }

    /** Super admin: every provider's status for every school, so gaps are visible at a glance. */
    public function platform(Request $request)
    {
        abort_unless($request->user('web')?->is_super_admin, 403);

        $schools = School::orderBy('name')->get();
        $rows = [];
        foreach ($schools as $school) {
            $rows[] = [
                'school' => ['id' => $school->id, 'name' => $school->name],
                'items' => collect(Catalogue::forSchool($school))->map(fn ($i) => ['key' => $i['key'], 'status' => $i['status']])->values(),
            ];
        }
        $catalogue = collect(Catalogue::forSchool(null))->map(fn ($i) => ['key' => $i['key'], 'name' => $i['name'], 'group' => $i['group'], 'where' => $i['where']])->values();

        return Inertia::render('Platform/Integrations', [
            'providers' => $catalogue,
            'rows' => $rows,
            'legend' => $this->legend(),
        ]);
    }

    private function groups(array $items): array
    {
        return collect(Catalogue::GROUPS)->map(fn ($g) => [
            'name' => $g,
            'items' => collect($items)->where('group', $g)->values(),
        ])->filter(fn ($g) => $g['items']->isNotEmpty())->values()->all();
    }

    private function legend(): array
    {
        return [
            Catalogue::CONNECTED => 'Connected',
            Catalogue::PARTIAL => 'Partly set up',
            Catalogue::NOT_SET => 'Not set up',
            Catalogue::NOT_BUILT => 'Not built yet',
        ];
    }
}
