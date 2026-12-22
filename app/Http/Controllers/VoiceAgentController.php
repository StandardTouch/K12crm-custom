<?php

namespace App\Http\Controllers;

use App\Models\IntegrationSetting;
use App\Services\VoiceAgent;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The assistant's server messages (checked by a shared secret), and the admin page that holds the keys. */
class VoiceAgentController extends Controller
{
    public function webhook(Request $request, string $school)
    {
        abort_unless(VoiceAgent::enabled(), 404);
        $secret = (string) VoiceAgent::config()['webhook_secret'];
        $header = (string) $request->header('x-vapi-secret', '');
        abort_unless($header !== '' && hash_equals($secret, $header), 403);

        return response()->json(VoiceAgent::handle($request->all()));
    }

    public function index()
    {
        $this->must('settings.edit');
        $config = VoiceAgent::config();

        return Inertia::render('VoiceAgent/Index', [
            'driver' => VoiceAgent::driver(),
            'assistantId' => (string) $config['assistant_id'],
            'phoneNumber' => (string) $config['phone_number'],
            'hasKey' => (string) $config['api_key'] !== '',
            'webhookUrl' => url('/s/'.Tenant::school()->slug.'/hooks/voice-agent'),
            'secret' => (string) $config['webhook_secret'],
            'tools' => ['book_tour'],
        ]);
    }

    public function save(Request $request)
    {
        $this->must('settings.edit');
        $data = $request->validate([
            'driver' => 'required|in:null,vapi', 'api_key' => 'nullable|string|max:300',
            'assistant_id' => 'nullable|string|max:120', 'phone_number' => 'nullable|string|max:30',
        ]);
        $current = IntegrationSetting::where('service', 'voice_agent')->first()?->config ?? [];
        $config = [
            'api_key' => trim((string) ($data['api_key'] ?? '')) ?: ($current['api_key'] ?? ''),
            'assistant_id' => trim((string) ($data['assistant_id'] ?? '')),
            'phone_number' => trim((string) ($data['phone_number'] ?? '')),
            'webhook_secret' => $current['webhook_secret'] ?? VoiceAgent::newSecret(),
        ];
        IntegrationSetting::updateOrCreate(['service' => 'voice_agent'], ['driver' => $data['driver'], 'config' => $config]);

        return $this->ok(__('ui.voice.voice_assistant_settings_saved'));
    }
}
