<?php

namespace App\Services\AiSales;

use App\Models\HermesProfile;
use App\Models\School;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Hermes connection and per-school profile setup. Connection details come from Settings > AI > Hermes
 * (stored encrypted on the school) or from the server environment. With no details the school stays on the Direct
 * driver and the status reads "Not connected".
 */
class Hermes
{
    public static function config(?School $school = null): array
    {
        $school ??= \App\Support\Tenant::school();
        $own = $school?->setting('hermes', []) ?? [];
        $admin = !empty($own['admin_key']) ? self::decrypt($own['admin_key']) : config('services.hermes.admin_key');

        return [
            'base_url' => $own['base_url'] ?? config('services.hermes.base_url'),
            'admin_key' => $admin,
            'route_pattern' => $own['route_pattern'] ?? config('services.hermes.route_pattern', '/p/school-{id}/v1'),
            'school_key' => !empty($own['school_key']) ? self::decrypt($own['school_key']) : null,
        ];
    }

    public static function connected(?School $school = null): bool
    {
        $c = self::config($school);

        return filled($c['base_url']) && filled($c['admin_key']);
    }

    public static function saveConfig(School $school, array $data): void
    {
        $current = $school->setting('hermes', []);
        $new = ['base_url' => $data['base_url'] ?? null, 'route_pattern' => $data['route_pattern'] ?? '/p/school-{id}/v1'];
        foreach (['admin_key', 'school_key'] as $k) {
            $new[$k] = filled($data[$k] ?? null) ? Crypt::encryptString($data[$k]) : ($current[$k] ?? null); // blank keeps the saved key
        }
        $school->update(['settings' => array_replace($school->settings ?? [], ['hermes' => $new])]);
    }

    /** Idempotent: a retry reuses the profile and the key, and only calls Hermes again for what is not done. */
    public static function provision(School $school): ?HermesProfile
    {
        if (!self::connected($school)) {
            return null;
        }
        $c = self::config($school);
        $profile = HermesProfile::withoutGlobalScopes()->firstOrCreate(
            ['school_id' => $school->id],
            ['profile' => 'school-'.$school->id, 'status' => 'Setting up', 'api_key' => $c['school_key'] ?: Str::random(48)],
        );
        $base = rtrim($c['base_url'], '/');
        $endpoint = $base.str_replace('{id}', (string) $school->id, $c['route_pattern']);
        $profile->attempts++;

        try {
            // 409 means the profile already exists, which is fine on a retry.
            $create = Http::withToken($c['admin_key'])->acceptJson()->timeout(20)
                ->post($base.'/admin/profiles', ['name' => $profile->profile, 'api_key' => $profile->api_key]);
            if (!$create->successful() && $create->status() !== 409) {
                throw new \RuntimeException('create_failed_'.$create->status());
            }
            // Ready only after an authenticated check with the school's own key.
            $check = Http::withToken($profile->api_key)->acceptJson()->timeout(20)->get($endpoint.'/health');
            if (!$check->successful()) {
                throw new \RuntimeException('verify_failed_'.$check->status());
            }
            $profile->fill(['status' => 'Ready', 'endpoint' => $endpoint, 'verified_at' => now(), 'last_error' => null]);
        } catch (\Throwable $e) {
            $profile->fill(['status' => 'Needs attention', 'endpoint' => $endpoint, 'last_error' => mb_substr($e->getMessage(), 0, 290)]);
        }
        $profile->save();

        return $profile;
    }

    private static function decrypt(string $v): ?string
    {
        try {
            return Crypt::decryptString($v);
        } catch (\Throwable) {
            return null;
        }
    }
}
