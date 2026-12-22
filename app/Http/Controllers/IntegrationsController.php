<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Services\Integrations\Catalogue;
use App\Services\Integrations\Defaults;
use Illuminate\Support\Facades\Http;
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
            'forms' => $this->forms($school),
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
            'forms' => $this->forms(null),
        ]);
    }

    /** School: save this school's overrides for one provider. Blank means use the platform default. */
    public function saveSchool(Request $request, string $provider)
    {
        $this->must('settings.edit');
        abort_unless(array_key_exists($provider, Defaults::FIELDS), 404);
        $data = $request->validate($this->rules($provider));
        Defaults::saveOverride(Tenant::school(), $provider, $data);

        return back()->with('success', __('settings.school_saved'));
    }

    /** Super admin: save the platform default for one provider. */
    public function savePlatform(Request $request, string $provider)
    {
        abort_unless($request->user('web')?->is_super_admin, 403);
        abort_unless(array_key_exists($provider, Defaults::FIELDS), 404);
        $data = $request->validate($this->rules($provider));
        Defaults::savePlatform($provider, $data, $request->user('web')->id);

        return back()->with('success', __('settings.platform_saved'));
    }

    /**
     * Read-only check of a connector using the key this school would use. Only calls that send nothing
     * and cost nothing (listing models, reading the key's details). Other providers are saved, not tested.
     */
    /** School: switch one connector on or off for this school. */
    public function toggleSchool(Request $request, string $provider)
    {
        $this->must('settings.edit');
        abort_unless(array_key_exists($provider, Defaults::FIELDS), 404);
        $data = $request->validate(['enabled' => 'required|boolean']);
        Defaults::setSchoolEnabled(Tenant::school(), $provider, (bool) $data['enabled']);

        return back()->with('success', __($data['enabled'] ? 'settings.switched_on' : 'settings.switched_off'));
    }

    /** Super admin: switch one connector on or off for every school that has no own switch. */
    public function togglePlatform(Request $request, string $provider)
    {
        abort_unless($request->user('web')?->is_super_admin, 403);
        abort_unless(array_key_exists($provider, Defaults::FIELDS), 404);
        $data = $request->validate(['enabled' => 'required|boolean']);
        Defaults::setPlatformEnabled($provider, (bool) $data['enabled'], $request->user('web')->id);

        return back()->with('success', __($data['enabled'] ? 'settings.platform_switch_on' : 'settings.platform_switch_off'));
    }

    public function test(Request $request, string $provider)
    {
        $this->must('settings.edit');
        $school = Tenant::school();

        $result = match ($provider) {
            'openrouter' => $this->check(fn () => Http::withToken((string) Defaults::effective($school, 'openrouter', 'api_key') ?: (string) \App\Services\Ai::openrouterKey($school))->timeout(10)->get('https://openrouter.ai/api/v1/auth/key')),
            'anthropic' => $this->check(fn () => Http::withHeaders(['x-api-key' => (string) \App\Services\Ai::anthropicKey($school), 'anthropic-version' => '2023-06-01'])->timeout(10)->get('https://api.anthropic.com/v1/models')),
            default => ['ok' => null, 'message' => __('settings.test_no_check')],
        };

        $flash = $result['ok'] === true ? 'success' : 'error';

        return back()->with($flash, $result['message']);
    }

    private function check(\Closure $call): array
    {
        try {
            $response = $call();
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => __('settings.test_unreachable', ['error' => $e->getMessage()])];
        }

        return $response->successful()
            ? ['ok' => true, 'message' => __('settings.test_ok')]
            : ['ok' => false, 'message' => __('settings.test_status', ['status' => $response->status()])];
    }

    /** Validation per field, from Defaults::FIELDS. */
    private function rules(string $provider): array
    {
        $rules = [];
        foreach (array_keys(Defaults::FIELDS[$provider]) as $field) {
            $rules[$field] = match ($field) {
                'port' => 'nullable|integer|min:1|max:65535',
                'encryption' => 'nullable|in:tls,ssl,none',
                'endpoint' => 'nullable|url|max:300',
                'from' => 'nullable|email|max:200',
                'sender_id' => 'nullable|string|max:11',
                default => 'nullable|string|max:300',
            };
        }

        return $rules;
    }

    /** Providers with a translated display name in integrations_hub.names. */
    private const NAMES = ['openrouter', 'anthropic', 'smtp', 'sms', 'unifonic'];

    /** Connectors that take a key or settings here, with the values each page may show. */
    private function forms(?School $school): array
    {
        return collect(Defaults::FIELDS)->map(fn ($fields, $key) => [
            'key' => $key,
            'name' => in_array($key, self::NAMES, true) ? __('integrations_hub.names.'.$key) : $key,
            'testable' => in_array($key, ['openrouter', 'anthropic'], true),
            'fields' => Defaults::view($school, $key),
            // Shows "in use" only where something is set. An unset, unconfigured connector stays off in the view.
            'enabled' => Defaults::isEnabled($school, $key) && collect(Defaults::view($school, $key))->contains(fn ($f) => $f['platform_set'] || $f['override_set']),
        ])->values()->all();
    }

    private function groups(array $items): array
    {
        return collect(Catalogue::GROUPS)->map(fn ($g) => [
            'name' => __('integrations_hub.groups.'.\Illuminate\Support\Str::slug($g, '_')),
            'items' => collect($items)->where('group', $g)->values(),
        ])->filter(fn ($g) => $g['items']->isNotEmpty())->values()->all();
    }

    private function legend(): array
    {
        return [
            Catalogue::CONNECTED => __('integrations_hub.legend.connected'),
            Catalogue::PARTIAL => __('integrations_hub.legend.partial'),
            Catalogue::NOT_SET => __('integrations_hub.legend.not_set'),
            Catalogue::NOT_BUILT => __('integrations_hub.legend.not_built'),
            Catalogue::DISABLED => __('integrations_hub.legend.disabled'),
        ];
    }
}
