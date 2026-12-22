<?php

namespace App\Services\Channels;

use App\Models\IntegrationSetting;

/** Picks the driver for a channel from the school's integration settings. The 'null' driver is always Null. Otherwise unknown or missing means the fake driver in demo schools and the Null driver in real schools. */
class Channels
{
    public static function for(string $channel): ChannelDriver
    {
        if ($channel === 'sms') {
            $sms = IntegrationSetting::where('service', 'sms')->first();
            $cfg = $sms?->config ?? [];

            // Switched off is not the same as never set up: it must not reach the demo driver.
            if ($sms?->driver === 'null') {
                return new NullChannel;
            }

            if (! \App\Services\Integrations\Defaults::isEnabled(\App\Support\Tenant::school(), 'unifonic')) {
                return self::fallback();
            }

            return match ($sms?->driver ?? 'fake') {
                // The school's own Unifonic values win. Blanks fall back to the platform defaults (or the school's override).
                'unifonic' => new UnifonicSms(
                    $cfg['api_key'] ?? \App\Services\Integrations\Defaults::effective(\App\Support\Tenant::school(), 'unifonic', 'app_sid') ?? '',
                    $cfg['sender_id'] ?? \App\Services\Integrations\Defaults::effective(\App\Support\Tenant::school(), 'unifonic', 'sender_id') ?? '',
                ),
                'fake' => self::fallback(),
                default => self::fallback(),
            };
        }

        $setting = IntegrationSetting::where('service', $channel === 'whatsapp' ? 'whatsapp' : 'email')->first();
        $driver = $setting?->driver ?? 'null';
        $cfg = $setting?->config ?? [];

        if ($setting?->driver === 'null') {
            return new NullChannel;
        }

        if ($channel === 'email') {
            return match ($driver) {
                'google' => new GoogleWorkspaceMailbox($cfg['access_token'] ?? '', $cfg['from'] ?? ''),
                'microsoft' => new MicrosoftMailbox($cfg['access_token'] ?? '', $cfg['from'] ?? ''),
                'smtp' => new SmtpMailbox($cfg, $cfg['from'] ?? ''),
                'fake' => self::fallback(),
                default => self::fallback(),
            };
        }

        return match ($driver) {
            'meta_cloud' => new MetaCloudWhatsApp($cfg['phone_number_id'] ?? '', $cfg['token'] ?? ''),
            'unifonic' => new UnifonicWhatsApp($cfg['app_sid'] ?? '', $cfg['sender'] ?? '', $cfg['endpoint'] ?? null),
            'twilio' => new TwilioWhatsApp($cfg['account_sid'] ?? '', $cfg['auth_token'] ?? '', $cfg['sender'] ?? $cfg['from'] ?? '', $cfg['endpoint'] ?? null),
            'fake' => self::fallback(),
            default => self::fallback(),
        };
    }

    private static function fallback(): ChannelDriver
    {
        return \App\Support\Tenant::school()?->is_demo ? new FakeChannel : new NullChannel;
    }
}
