<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Jobs\ProvisionHermesProfile;
use App\Models\HermesProfile;
use App\Models\School;
use App\Services\Ai;
use App\Services\AiSales\Hermes;
use App\Services\SupportMode;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Platform area: one school's Hermes connection. Super admin only (EnsureSuperAdmin). Secrets are never sent to the page. */
class HermesController extends Controller
{
    public function show(int $schoolId)
    {
        $school = School::findOrFail($schoolId);
        $c = Hermes::config($school);

        return Inertia::render('Platform/Hermes', [
            'school' => ['id' => $school->id, 'name' => $school->name],
            'connected' => Hermes::connected($school),
            'base_url' => $c['base_url'],
            'route_pattern' => $c['route_pattern'],
            'school_ref' => $c['school_ref'],
            'cf_client_id' => $c['cf_client_id'],
            'cf_secret_set' => filled($c['cf_client_secret']),
            'admin_key_set' => filled($c['admin_key']),
            'school_key_set' => filled($c['school_key']),
            // Platform area: the school scope is bypassed on purpose.
            'profile' => HermesProfile::withoutGlobalScopes()->where('school_id', $school->id)->first()?->only(['profile', 'status', 'last_error', 'verified_at']),
        ]);
    }

    public function save(Request $request, int $schoolId)
    {
        $school = School::findOrFail($schoolId);
        $data = $request->validate([
            'base_url' => 'nullable|url|max:200', 'route_pattern' => 'nullable|string|max:120', 'admin_key' => 'nullable|string|max:300',
            'school_key' => 'nullable|string|max:300', 'school_ref' => 'nullable|string|max:60', 'cf_client_id' => 'nullable|string|max:200', 'cf_client_secret' => 'nullable|string|max:300',
        ]);
        Hermes::saveConfig($school, $data);
        // Only the names of the fields that were filled in, never their values.
        SupportMode::record($request, $request->user('web'), 'hermes.saved', $school, ['fields' => array_keys(array_filter($data, fn ($v) => filled($v)))]);

        return $this->ok(__('aiSales.hermes_saved'));
    }

    public function provision(Request $request, int $schoolId)
    {
        $school = School::findOrFail($schoolId);
        if (! Ai::enabled($school)) {
            return back()->with('error', __('settings.hermes_needs_ai'));
        }
        ProvisionHermesProfile::dispatch($school->id);
        SupportMode::record($request, $request->user('web'), 'hermes.provision', $school);

        return $this->ok(__('aiSales.hermes_queued'));
    }
}
