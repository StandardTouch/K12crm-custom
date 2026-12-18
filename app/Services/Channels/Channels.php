<?php

namespace App\Services\Channels;

use App\Models\IntegrationSetting;

/** Picks the driver for a channel from the school's integration settings. Unknown or unconfigured means the fake driver. */
class Channels
{
    public static function for(string $channel): ChannelDriver
    {
        // SMS has no real provider yet (Unifonic is the planned first one). Until then it always uses the fake driver.
        if ($channel === 'sms') {
            return new FakeChannel;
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
            'unifonic', 'twilio' => new BspStub($driver),
            default => new FakeChannel,
        };
    }
}
