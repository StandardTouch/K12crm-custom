<?php

namespace App\Http\Controllers;

use App\Models\Campus;
use App\Models\Grade;
use App\Models\KnowledgeEntry;
use App\Models\School;
use App\Models\User;
use App\Models\DocumentType;
use App\Models\Workflow;
use App\Models\IntegrationSetting;
use App\Models\MarketingCampaign;
use App\Models\FeeItem;
use App\Models\ApplicationForm;
use App\Support\Access;
use App\Services\Ai;
use App\Services\StaffMembers;
use Database\Seeders\DemoSeeder;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SettingsController extends Controller
{
    /** Colour themes. Each one is a set of CSS variables. Standard Touch is the mock default. */
    public const THEMES = [
        'standard' => ['name' => 'Brand default', 'brand-primary' => '#8E3A9D', 'brand-accent' => '#FDB913', 'brand-danger' => '#E0287D', 'brand-info' => '#5BC5E8'],
        'ocean' => ['name' => 'Ocean', 'brand-primary' => '#1D4E89', 'brand-accent' => '#F2A541', 'brand-danger' => '#C8553D', 'brand-info' => '#4FB0C6'],
        'forest' => ['name' => 'Forest', 'brand-primary' => '#2F6B4F', 'brand-accent' => '#E9C46A', 'brand-danger' => '#D1495B', 'brand-info' => '#7FB685'],
        'slate' => ['name' => 'Slate', 'brand-primary' => '#3D4B5C', 'brand-accent' => '#F4A261', 'brand-danger' => '#E76F51', 'brand-info' => '#8AB6D6'],
    ];

    public const SETUP_STEPS = ['profile', 'campuses', 'grades', 'staff', 'integrations', 'forms'];

    public function index()
    {
        $this->must('settings.view');
        $school = Tenant::school();

        return Inertia::render('Settings/Index', [
            'school' => ['name' => $school->name, 'city' => $school->city, 'currency' => $school->currency, 'vat' => $school->vat_basis_points / 100, 'theme' => $school->theme, 'tagline' => $school->tagline, 'timezone' => $school->timezone, 'isDemo' => $school->isDemo()],
            'themes' => collect(self::THEMES)->map(fn ($t, $k) => ['key' => $k] + $t)->values(),
            'campuses' => Campus::orderBy('name')->get(['id', 'name']),
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name']),
            'staff' => User::whereIn('id', StaffMembers::activeUserIds($school->id))->orderBy('name')->get()->map(fn ($u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'roles' => $u->getRoleNames()->values(),
            ]),
            'roles' => array_keys(Access::ROLES),
            'assignableRoles' => StaffMembers::assignableRoles(),
            'canInvite' => (bool) auth('web')->user()?->can('users.edit'),
            'integrations' => ['whatsapp', 'telephony', 'sms', 'email', 'payments', 'lead_sources', 'calendar', 'sis', 'llm'],
            'driverMap' => IntegrationSetting::pluck('driver', 'service'),
            'knowledge' => KnowledgeEntry::orderBy('topic')->get(['id', 'language', 'topic', 'question', 'answer']),
            'documentTypes' => DocumentType::orderBy('name')->get(['id', 'name', 'is_confidential']),
            'customFields' => [['entity' => 'Inquiry', 'name' => 'Preferred curriculum', 'type' => 'select'], ['entity' => 'Student', 'name' => 'Sibling at school', 'type' => 'checkbox']],
            'featureFlags' => ['ai_assistant' => true, 'ai_staff' => true, 'whatsapp_inbox' => true, 'ivr' => true, 'custom_report_builder' => false],
            'setup' => collect(self::SETUP_STEPS)->map(fn ($k) => [
                'key' => $k,
                'done' => (bool) ($school->setting('setup.'.$k) ?? false),
                'skipped' => (bool) ($school->setting('setup.'.$k.'_skipped') ?? false),
            ])->values(),
            'goLive' => \App\Services\GoLive::checks($school),
            'canEdit' => (bool) auth()->user()?->can('settings.edit'),
            'ai' => Ai::aiSettings($school) + ['keyConfigured' => [
                'anthropic' => Ai::providerKeyConfigured('anthropic'),
                'openrouter' => Ai::providerKeyConfigured('openrouter'),
            ]],
            'aiModels' => self::AI_MODEL_SUGGESTIONS,
            'aiFeatures' => Ai::FEATURES,
            'hermes' => [
                'connected' => \App\Services\AiSales\Hermes::connected($school),
                'base_url' => \App\Services\AiSales\Hermes::config($school)['base_url'],
                'route_pattern' => \App\Services\AiSales\Hermes::config($school)['route_pattern'],
                'school_ref' => \App\Services\AiSales\Hermes::config($school)['school_ref'],
                'cf_client_id' => \App\Services\AiSales\Hermes::config($school)['cf_client_id'],
                'cf_secret_set' => filled(\App\Services\AiSales\Hermes::config($school)['cf_client_secret']),
                'admin_key_set' => filled(\App\Services\AiSales\Hermes::config($school)['admin_key']),
                'school_key_set' => filled(\App\Services\AiSales\Hermes::config($school)['school_key']),
                'profile' => \App\Models\HermesProfile::first()?->only(['profile', 'status', 'last_error', 'verified_at']),
            ],
            'playbooks' => \App\Models\Playbook::latest()->get(),
            'spend' => [
                'month' => round(Ai::monthSpend($school), 4),
                'cap' => Ai::spendCapUsd($school),
                'capIsDefault' => $school->setting('ai.spend_cap_usd') === null,
                'hasOwnKey' => (bool) $school->setting('ai_keys.openrouter'),
            ],
            'demoSections' => collect(DemoSeeder::SECTIONS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'loaded' => $this->sectionLoaded($school, $key)])->values(),
        ]);
    }

    /** Suggested model ids. Any OpenRouter model id can be typed in; these are only starting points. */
    public const AI_MODEL_SUGGESTIONS = [
        'anthropic' => ['claude-haiku-5-5', 'claude-sonnet-5-5', 'claude-opus-5-5'],
        'openrouter' => ['anthropic/claude-haiku-4.5', 'openai/gpt-4o-mini', 'google/gemini-2.5-flash', 'meta-llama/llama-3.3-70b-instruct'],
    ];

    /** Saves the school's AI switches, provider and model. The key itself is only ever read from the server environment. */
    public function saveAi(Request $request)
    {
        $this->must('settings.edit');
        $data = $request->validate([
            'enabled' => 'required|boolean',
            'coach' => 'nullable|boolean',
            'records' => 'nullable|boolean',
            'provider' => 'required|in:anthropic,openrouter',
            'model' => 'nullable|string|max:120',
            'features' => 'nullable|array',
            'features.*' => 'boolean',
            'forecast_days' => 'nullable|integer|min:7|max:365',
            'autopilot' => 'nullable|array',
            'autopilot.followup_limit' => 'nullable|integer|min:1|max:10',
            'autopilot.hours_start' => 'nullable|integer|min:0|max:23',
            'autopilot.hours_end' => 'nullable|integer|min:1|max:24',
            'autopilot.blocked_days' => 'nullable|array',
            'autopilot.blocked_days.*' => 'integer|min:0|max:6',
        ]);
        $school = Tenant::school();
        $data['spend_cap_usd'] = $school->setting('ai.spend_cap_usd'); // kept by the spend form, not reset here
        // Only known feature names are stored. Everything not ticked is off.
        $data['features'] = collect(array_keys(Ai::FEATURES))->mapWithKeys(fn ($f) => [$f => (bool) ($data['features'][$f] ?? false)])->all();
        $data['autopilot'] = array_filter($data['autopilot'] ?? [], fn ($v) => $v !== null);
        $data = array_filter($data, fn ($v) => $v !== null);
        $wasOn = Ai::aiSettings($school)['enabled'];
        // The update replaces the whole ai array, so keep who turned AI on and when.
        $prev = Ai::aiSettings($school);
        if ($wasOn) {
            foreach (['enabled_by', 'enabled_at'] as $k) {
                if (isset($prev[$k])) {
                    $data[$k] = $prev[$k];
                }
            }
        } elseif ($data['enabled']) {
            $data['enabled_by'] = auth('web')->id();
            $data['enabled_at'] = now()->toIso8601String();
        }
        $school->update(['settings' => array_replace($school->settings ?? [], ['ai' => $data])]);
        if (! $wasOn && $data['enabled']) {
            \App\Jobs\ProvisionHermesProfile::dispatch($school->id);
        }
        if ($wasOn && !$data['enabled'] || ($wasOn && !$data['features']['autopilot'])) {
            \App\Services\AiSales\Autopilot::stopAll($data['enabled'] ? 'autopilot_off' : 'engine_off');
        }

        return $this->ok(__('settings.ai_saved'));
    }

    /** Channel accounts: WhatsApp (Meta Cloud API or a BSP stub) and mailboxes (Google, Microsoft 365 or SMTP). Secrets are stored encrypted. */
    public function saveChannel(Request $request)
    {
        $this->must('settings.edit');
        if ($request->input('driver') === 'fake' && ! Tenant::school()->isDemo()) {
            return back()->with('error', __('settings.fake_demo_only'));
        }
        $data = $request->validate([
            'service' => 'required|in:whatsapp,email,lead_ads,sis,erpnext,telephony,sms,payments',
            'driver' => 'required|in:null,meta_cloud,unifonic,twilio,google,microsoft,smtp,fake,meta,csv,webhook,erpnext,ziwo,hyperpay',
            'sender_id' => 'nullable|string|max:11',
            'entity_id' => 'nullable|string|max:100',
            'mode' => 'nullable|in:test,live',
            'url' => 'nullable|url|max:300',
            'secret' => 'nullable|string|max:300',
            'api_key' => 'nullable|string|max:200',
            'api_secret' => 'nullable|string|max:300',
            'google_key' => 'nullable|string|max:300',
            'snapchat_secret' => 'nullable|string|max:300',
            'tiktok_secret' => 'nullable|string|max:300',
            'app_secret' => 'nullable|string|max:300',
            'verify_token' => 'nullable|string|max:300',
            'phone_number_id' => 'nullable|string|max:60',
            'token' => 'nullable|string|max:500',
            'access_token' => 'nullable|string|max:2000',
            'from' => 'nullable|email|max:200',
            'host' => 'nullable|string|max:200',
            'port' => 'nullable|integer|min:1|max:65535',
            'encryption' => 'nullable|in:tls,ssl,none',
            'username' => 'nullable|string|max:200',
            'password' => 'nullable|string|max:300',
            'app_sid' => 'nullable|string|max:300',
            'sender' => 'nullable|string|max:40',
            'account_sid' => 'nullable|string|max:100',
            'auth_token' => 'nullable|string|max:300',
            'endpoint' => 'nullable|url|max:300',
        ]);
        $allowed = match ($data['service']) {
            'whatsapp' => ['null', 'meta_cloud', 'unifonic', 'twilio'],
            'lead_ads' => ['fake', 'meta'],
            'sis' => ['fake', 'csv', 'webhook'],
            'erpnext' => ['fake', 'erpnext'],
            'telephony' => ['fake', 'ziwo'],
            'sms' => ['fake', 'unifonic'],
            'payments' => ['fake', 'hyperpay'],
            default => ['null', 'google', 'microsoft', 'smtp'],
        };
        abort_unless(in_array($data['driver'], $allowed, true), 422, 'That driver does not belong to this channel.');

        $setting = IntegrationSetting::firstOrNew(['service' => $data['service']]);
        $current = $setting->exists ? ($setting->config ?? []) : [];
        $keys = ['app_sid', 'sender', 'account_sid', 'auth_token', 'endpoint', 'phone_number_id', 'token', 'access_token', 'from', 'host', 'port', 'encryption', 'username', 'password', 'app_secret', 'verify_token', 'url', 'secret', 'api_key', 'api_secret', 'google_key', 'secret', 'sender_id', 'entity_id', 'mode', 'snapchat_secret', 'tiktok_secret'];
        $config = $current;
        foreach ($keys as $k) {
            if (array_key_exists($k, $data) && filled($data[$k])) {
                $config[$k] = $data[$k];   // blank keeps the saved secret
            }
        }
        $setting->fill(['driver' => $data['driver'], 'config' => $config])->save();

        return $this->ok(__('aiSales.saved'));
    }

    /** Per-school OpenRouter key (encrypted) and a monthly spend cap in USD. 0 means no cap. */
    public function saveAiSpend(Request $request)
    {
        $this->must('settings.edit');
        $data = $request->validate(['openrouter_key' => 'nullable|string|max:300', 'spend_cap_usd' => 'nullable|numeric|min:0|max:100000']);
        $school = Tenant::school();
        $keys = $school->setting('ai_keys', []);
        if (filled($data['openrouter_key'] ?? null)) {
            $keys['openrouter'] = \Illuminate\Support\Facades\Crypt::encryptString($data['openrouter_key']);
        }
        $ai = $school->setting('ai', []);
        // An empty field means the platform default cap. Only an explicit 0 means no cap.
        if ($data['spend_cap_usd'] === null) {
            unset($ai['spend_cap_usd']);
        } else {
            $ai['spend_cap_usd'] = (float) $data['spend_cap_usd'];
        }
        $school->update(['settings' => array_replace($school->settings ?? [], ['ai_keys' => $keys, 'ai' => $ai])]);

        return $this->ok(__('aiSales.saved'));
    }

    public function saveHermes(Request $request)
    {
        $this->must('settings.edit');
        $data = $request->validate(['base_url' => 'nullable|url|max:200', 'route_pattern' => 'nullable|string|max:120', 'admin_key' => 'nullable|string|max:300', 'school_key' => 'nullable|string|max:300', 'school_ref' => 'nullable|string|max:60', 'cf_client_id' => 'nullable|string|max:200', 'cf_client_secret' => 'nullable|string|max:300']);
        \App\Services\AiSales\Hermes::saveConfig(Tenant::school(), $data);

        return $this->ok(__('aiSales.saved'));
    }

    public function provisionHermes()
    {
        $this->must('settings.edit');
        if (! Ai::enabled()) {
            return back()->with('error', __('settings.hermes_needs_ai'));
        }
        \App\Jobs\ProvisionHermesProfile::dispatch(Tenant::id());

        return $this->ok(__('aiSales.hermes_queued'));
    }

    /** One-word test call with the saved provider and model. */
    public function testAi(Request $request)
    {
        $this->must('settings.edit');

        return response()->json(Ai::testConnection(Ai::aiSettings(Tenant::school())));
    }

    /** Loads the chosen demo sections into this school. Sections already loaded are skipped. */
    public function loadDemo(Request $request)
    {
        $this->must('settings.edit');
        abort_unless(Tenant::school()->isDemo(), 403, __('settings.demo_only'));
        $data = $request->validate(['sections' => 'required|array|min:1', 'sections.*' => 'string']);
        $sections = array_values(array_intersect($data['sections'], array_keys(DemoSeeder::SECTIONS)));
        abort_if(!$sections, 422);

        $report = (new DemoSeeder)->loadSections(Tenant::school(), $sections);

        return back()->with('success', __('settings.demo_loaded', ['sections' => implode(', ', $report['loaded']) ?: '-', 'skipped' => implode(', ', $report['skipped']) ?: '-']));
    }

    /** Whether the demo rows for a section already exist in this school. */
    private function sectionLoaded(School $school, string $key): bool
    {
        return (new DemoSeeder)->sectionLoaded($school, $key);
    }

    public function theme(Request $request)
    {
        $this->must('settings.edit');
        $data = $request->validate(['theme' => 'required|in:'.implode(',', array_keys(self::THEMES))]);
        Tenant::school()->update(['theme' => $data['theme']]);

        return $this->ok('Colour theme updated.');
    }

    /** Removes this school's demo records. School setup, real staff and real records are kept. */
    public function removeDemo(Request $request)
    {
        $this->must('settings.edit');
        $counts = \App\Services\DemoData::remove(Tenant::id());

        return back()->with('success', __('settings.demo_removed', ['count' => array_sum($counts)]));
    }

    public function integration(Request $request)
    {
        $this->must('settings.edit');
        $data = $request->validate(['service' => 'required|string', 'driver' => 'required|in:fake,real,null']);
        if ($data['driver'] === 'fake' && ! Tenant::school()->isDemo()) {
            return back()->with('error', __('settings.fake_demo_only'));
        }
        IntegrationSetting::updateOrCreate(['service' => $data['service']], ['driver' => $data['driver']]);

        return $this->ok(__('settings.integration_saved'));
    }

    public function knowledgeStore(Request $request)
    {
        $this->must('settings.edit');
        $data = $request->validate(['language' => 'required|in:en,ar', 'topic' => 'required|string|max:40', 'question' => 'required|string|max:200', 'answer' => 'required|string|max:1000']);
        KnowledgeEntry::create($data);

        return $this->ok('Answer added to the knowledge base.');
    }

    /** Setup wizard step: save the step's answers, or skip it. Both count as handled. */
    public function setupStep(Request $request, string $step)
    {
        $this->must('settings.edit');
        abort_unless(in_array($step, self::SETUP_STEPS, true), 404);

        $school = Tenant::school();
        $settings = $school->settings ?? [];

        if ($request->boolean('skip')) {
            $settings['setup'][$step.'_skipped'] = true;
            $settings['setup'][$step] = false;
            $school->update(['settings' => $settings]);

            return $this->ok(__('settings.setupSkipped'));
        }

        $data = $request->validate([
            'name' => 'nullable|string|max:120', 'city' => 'nullable|string|max:80', 'tagline' => 'nullable|string|max:160',
            'campus_names' => 'nullable|string|max:400',
            'theme' => 'nullable|in:'.implode(',', array_keys(self::THEMES)),
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
        ]);

        if ($step === 'profile') {
            $school->update(array_filter(['name' => $data['name'] ?? null, 'city' => $data['city'] ?? null, 'tagline' => $data['tagline'] ?? null, 'theme' => $data['theme'] ?? null]));
            if ($request->hasFile('logo')) {
                $this->storeLogo($school, $request->file('logo'));
            }
        }
        if ($step === 'campuses' && !empty($data['campus_names'])) {
            foreach (array_filter(array_map('trim', explode(',', $data['campus_names']))) as $name) {
                Campus::firstOrCreate(['name' => $name]);
            }
        }
        $settings['setup'][$step] = true;
        $settings['setup'][$step.'_skipped'] = false;
        $school->update(['settings' => $settings]);

        return $this->ok(__('settings.setupSaved'));
    }

    /**
     * Stores a school logo under public/uploads/logos so it survives deploys
     * (the deploy never removes files it did not ship). Replaces the previous
     * uploaded logo, and only ever deletes files in that folder.
     */
    private function storeLogo(School $school, \Illuminate\Http\UploadedFile $file): void
    {
        $dir = public_path('uploads/logos');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $name = 'school-'.$school->id.'-'.\Illuminate\Support\Str::random(10).'.'.strtolower($file->extension());
        $file->move($dir, $name);

        $old = $school->logo_path;
        if ($old && str_starts_with($old, '/uploads/logos/')) {
            $oldFile = public_path(ltrim($old, '/'));
            if (is_file($oldFile)) {
                @unlink($oldFile);
            }
        }
        $school->update(['logo_path' => '/uploads/logos/'.$name]);
    }
}
