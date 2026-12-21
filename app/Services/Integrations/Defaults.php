<?php

namespace App\Services\Integrations;

use App\Models\PlatformSetting;
use App\Models\School;

/**
 * Platform defaults for connectors, with a per-school override. A school's own non-empty value wins,
 * otherwise the platform default is used. Secret fields are never sent back to the browser.
 */
class Defaults
{
    /** provider => field => [label, secret] */
    public const FIELDS = [
        'openrouter' => ['api_key' => ['API key', true]],
        'anthropic' => ['api_key' => ['API key', true]],
        'smtp' => [
            'host' => ['Host', false], 'port' => ['Port', false], 'encryption' => ['Encryption (tls, ssl or none)', false],
            'username' => ['Username', false], 'password' => ['Password', true], 'from' => ['From address', false],
        ],
        'sms' => [
            'endpoint' => ['Send URL', false], 'api_key' => ['API key', true], 'sender_id' => ['Sender name (up to 11 characters)', false],
        ],
        'unifonic' => [
            'app_sid' => ['AppSid (from the Unifonic console)', true], 'sender_id' => ['Sender ID (up to 11 characters)', false],
        ],
    ];

    /** The stored platform value for one field, or null when unset. */
    public static function platform(string $provider, string $field): ?string
    {
        $row = PlatformSetting::where('key', $provider)->first();

        return filled($row?->value[$field] ?? null) ? (string) $row->value[$field] : null;
    }

    /** The school's own override for one field, or null when the school uses the default. */
    public static function override(?School $school, string $provider, string $field): ?string
    {
        $v = $school?->setting("integrations.$provider.$field");

        return filled($v) ? (string) $v : null;
    }

    /** What the connector should use for this school: the school's override, else the platform default. */
    public static function effective(?School $school, string $provider, string $field): ?string
    {
        return self::override($school, $provider, $field) ?? self::platform($provider, $field);
    }

    /**
     * On or off. A school's own switch wins, then the platform switch. If neither was ever set, the
     * connector stays on, so anything working today keeps working. Only an explicit "off" turns it off.
     */
    public static function isEnabled(?School $school, string $provider): bool
    {
        $school ??= null;
        $own = $school?->setting("integrations.$provider.enabled");
        if ($own !== null) {
            return (bool) $own;
        }
        $row = PlatformSetting::where('key', $provider)->first();

        return ($row?->value['enabled'] ?? true) !== false;
    }

    /** The school's switch. */
    public static function setSchoolEnabled(School $school, string $provider, bool $on): void
    {
        $settings = $school->settings ?? [];
        data_set($settings, "integrations.$provider.enabled", $on);
        $school->update(['settings' => $settings]);
    }

    /** The platform switch for one provider. */
    public static function setPlatformEnabled(string $provider, bool $on, ?int $userId): void
    {
        $row = PlatformSetting::firstOrNew(['key' => $provider]);
        $values = $row->exists ? (array) $row->value : [];
        $values['enabled'] = $on;
        $row->value = $values;
        $row->updated_by = $userId;
        $row->save();
    }

    /** Saves platform values. A blank secret keeps the existing value. */
    public static function savePlatform(string $provider, array $input, ?int $userId): void
    {
        $row = PlatformSetting::firstOrNew(['key' => $provider]);
        $values = $row->exists ? (array) $row->value : [];
        foreach (self::FIELDS[$provider] as $field => [$label, $secret]) {
            if (array_key_exists($field, $input)) {
                if ($secret && blank($input[$field])) {
                    continue;
                }
                $values[$field] = blank($input[$field]) ? null : trim((string) $input[$field]);
            }
        }
        $row->value = $values;
        $row->updated_by = $userId;
        $row->save();
    }

    /** Saves a school's overrides. Blank means "use the platform default". */
    public static function saveOverride(School $school, string $provider, array $input): void
    {
        $settings = $school->settings ?? [];
        foreach (self::FIELDS[$provider] as $field => [$label, $secret]) {
            if (! array_key_exists($field, $input)) {
                continue;
            }
            if ($secret && blank($input[$field])) {
                continue;
            }
            data_set($settings, "integrations.$provider.$field", blank($input[$field]) ? null : trim((string) $input[$field]));
        }
        $school->update(['settings' => $settings]);
    }

    /** What a page may show for one provider: non-secret values, and for secrets only whether they are set. */
    public static function view(?School $school, string $provider): array
    {
        $out = [];
        foreach (self::FIELDS[$provider] as $field => [$label, $secret]) {
            $platform = self::platform($provider, $field);
            $override = $school ? self::override($school, $provider, $field) : null;
            $out[$field] = [
                'label' => $label,
                'secret' => $secret,
                'platform_set' => $platform !== null,
                'platform_value' => $secret ? null : $platform,
                'override_set' => $override !== null,
                'override_value' => $secret ? null : $override,
            ];
        }

        return $out;
    }
}
