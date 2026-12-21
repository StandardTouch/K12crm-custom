<?php

namespace App\Services\AiSales;

use App\Models\HermesProfile;
use App\Models\School;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Hermes connection and per-school profile setup. Connection details come from Settings > AI > Hermes
 * (stored encrypted on the school) or from the server environment. With no details the school stays on the Direct
 * driver and the status reads "Not connected".
 *
 * Hermes sits behind Cloudflare Access, so every call also sends the Access service token. The token is shared
 * through the environment and can be overridden per school. The admin key is optional: without it, the school's
 * own key is used and the CRM does not create the profile on Hermes.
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
            'school_ref' => self::schoolRef($school, $own),
            'school_key' => !empty($own['school_key']) ? self::decrypt($own['school_key']) : null,
            'cf_client_id' => $own['cf_client_id'] ?? config('services.hermes.cf_access_client_id'),
            'cf_client_secret' => !empty($own['cf_client_secret']) ? self::decrypt($own['cf_client_secret']) : config('services.hermes.cf_access_client_secret'),
        ];
    }

    /** The school's id on Hermes: typed by the admin, else the default for a known school, else its CRM slug. */
    public static function schoolRef(?School $school, array $own = []): string
    {
        if (filled($own['school_ref'] ?? null)) {
            return $own['school_ref'];
        }

        return config('services.hermes.school_refs.'.$school?->slug) ?: (string) $school?->slug;
    }

    public static function connected(?School $school = null): bool
    {
        $c = self::config($school);

        return filled($c['base_url']) && (filled($c['admin_key']) || filled($c['school_key']));
    }

    public static function saveConfig(School $school, array $data): void
    {
        $current = $school->setting('hermes', []);
        $new = [
            'base_url' => $data['base_url'] ?? null,
            'route_pattern' => $data['route_pattern'] ?? '/p/school-{id}/v1',
            'school_ref' => filled($data['school_ref'] ?? null) ? Str::slug($data['school_ref']) : ($current['school_ref'] ?? null),
            'cf_client_id' => filled($data['cf_client_id'] ?? null) ? trim($data['cf_client_id']) : ($current['cf_client_id'] ?? null),
        ];
        foreach (['admin_key', 'school_key', 'cf_client_secret'] as $k) {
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
        $endpoint = $base.str_replace('{id}', $c['school_ref'], $c['route_pattern']);
        $profile->attempts++;

        try {
            if (filled($c['admin_key'])) {
                // 409 means the profile already exists, which is fine on a retry.
                $create = self::http($c, $c['admin_key'])
                    ->post($base.'/admin/profiles', ['name' => $profile->profile, 'api_key' => $profile->api_key]);
                if (!$create->successful() && $create->status() !== 409) {
                    throw new \RuntimeException('create_failed_'.$create->status());
                }
            } elseif (blank($c['school_key'])) {
                throw new \RuntimeException('school_key_missing');
            }
            // Ready only after an authenticated check with the school's own key.
            $check = self::http($c, $profile->api_key)->get($endpoint.'/health');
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

    /** A JSON request to Hermes with the bearer token and, when set, the Cloudflare Access service token. */
    public static function http(array $config, string $bearer): PendingRequest
    {
        $request = Http::withToken($bearer)->acceptJson()->timeout(20);
        if (filled($config['cf_client_id'] ?? null) && filled($config['cf_client_secret'] ?? null)) {
            $request = $request->withHeaders([
                'CF-Access-Client-Id' => $config['cf_client_id'],
                'CF-Access-Client-Secret' => $config['cf_client_secret'],
            ]);
        }

        return $request;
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
