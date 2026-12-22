<?php

namespace App\Services;

use App\Models\Call;
use App\Models\IntegrationSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Click to call. The Fake driver rings nobody and only records the call. The ZIWO driver asks the
 * phone system to ring the agent's extension first, then the number.
 *
 * [assumed] The ZIWO path is not confirmed. The default below is a placeholder, and the telephony
 * settings can change it (dial_path), so it can be fixed without a code change.
 */
class Dialer
{
    public const DEFAULT_DIAL_PATH = '/api/click-to-call';

    public static function dial(User $user, string $number, ?Model $subject): Call
    {
        $e164 = LeadIntake::normalisePhone($number);
        abort_unless($e164, 422, 'That is not a valid phone number.');

        $setting = IntegrationSetting::where('service', 'telephony')->first();
        $driver = $setting?->driver ?? (\App\Support\Tenant::school()?->is_demo ? 'fake' : 'null');
        $cfg = $setting?->config ?? [];

        abort_if($driver === 'null', 422, __('messaging.flash.not_configured'));
        if ($driver === 'ziwo' && ! $user->telephony_agent) {
            abort(422, 'Ask an admin to set your phone extension first.');
        }

        $providerCallId = $driver === 'ziwo'
            ? self::ziwoDial($cfg, $user->telephony_agent, $e164)
            : 'fake-'.Str::uuid();

        return DB::transaction(function () use ($user, $e164, $subject, $providerCallId) {
            $call = Call::create([
                'from_number' => $e164,
                'direction' => 'out',
                'outcome' => 'Dialed',
                'language' => 'en',
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'provider_call_id' => $providerCallId,
                'dialed_by_id' => $user->id,
            ]);

            if ($subject) {
                Activities::log($subject, 'call', "Called {$e164}", $user->id);
            }

            return $call;
        });
    }

    private static function ziwoDial(array $cfg, string $agent, string $number): string
    {
        $base = rtrim((string) ($cfg['base_url'] ?? ''), '/');
        abort_unless($base && ! empty($cfg['api_key']), 422, 'The phone system is not connected yet.');

        $response = Http::withToken($cfg['api_key'])->acceptJson()->timeout(15)
            ->post($base.($cfg['dial_path'] ?? self::DEFAULT_DIAL_PATH), ['agent' => $agent, 'number' => $number]);

        abort_unless($response->successful(), 502, 'The phone system did not start the call.');

        return (string) ($response->json('call_id') ?? $response->json('id') ?? 'ziwo-'.Str::uuid());
    }
}
