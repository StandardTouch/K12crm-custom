<?php

namespace App\Services\Channels;

use App\Models\IntegrationSetting;

/** Picks the driver for a channel from the school's integration settings. Unknown or unconfigured means the fake driver. */
class Channels
{
    public static function for(string $channel): ChannelDriver
    {
        if ($channel === 'sms') {
            $sms = IntegrationSetting::where('service', 'sms')->first();
            $cfg = $sms?->config ?? [];

            if (! \App\Services\Integrations\Defaults::isEnabled(\App\Support\Tenant::school(), 'unifonic')) {
                return new FakeChannel;
            }

            return match ($sms?->driver ?? 'fake') {
                // The school's own Unifonic values win. Blanks fall back to the platform defaults (or the school's override).
                'unifonic' => new UnifonicSms(
                    $cfg['api_key'] ?? \App\Services\Integrations\Defaults::effective(\App\Support\Tenant::school(), 'unifonic', 'app_sid') ?? '',
                    $cfg['sender_id'] ?? \App\Services\Integrations\Defaults::effective(\App\Support\Tenant::school(), 'unifonic', 'sender_id') ?? '',
                ),
                default => new FakeChannel,
            };
        }

        $setting = IntegrationSetting::where('service', $channel === 'whatsapp' ? 'whatsapp' : 'email')->first();
        $driver = $setting?->driver ?? 'null';
        $cfg = $setting?->config ?? [];

        if ($channel === 'email') {
            return match ($driver) {
                'google' => new GoogleWorkspaceMailbox($cfg['access_token'] ?? '', $cfg['from'] ?? ''),
                'microsoft' => new MicrosoftMailbox($cfg['access_token'] ?? '', $cfg['from'] ?? ''),
                'smtp' => new SmtpMailbox($cfg, $cfg['from'] ?? ''),
                default => new FakeChannel,
            };
        }

        return match ($driver) {
            'meta_cloud' => new MetaCloudWhatsApp($cfg['phone_number_id'] ?? '', $cfg['token'] ?? ''),
            'unifonic' => new UnifonicWhatsApp($cfg['app_sid'] ?? '', $cfg['sender'] ?? '', $cfg['endpoint'] ?? null),
            'twilio' => new TwilioWhatsApp($cfg['account_sid'] ?? '', $cfg['auth_token'] ?? '', $cfg['sender'] ?? $cfg['from'] ?? '', $cfg['endpoint'] ?? null),
            default => new FakeChannel,
        };
    }
}
