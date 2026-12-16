<?php

namespace App\Services\Channels;

use App\Models\IntegrationSetting;

/** Picks the driver for a channel from the school's integration settings. Unknown or unconfigured means the fake driver. */
class Channels
{
    public static function for(string $channel): ChannelDriver
    {
        $setting = IntegrationSetting::where('service', $channel === 'whatsapp' ? 'whatsapp' : 'email')->first();
        $driver = $setting?->driver ?? 'null';
        $cfg = $setting?->config ?? [];

        return match ($driver) {
            'meta_cloud' => new MetaCloudWhatsApp($cfg['phone_number_id'] ?? '', $cfg['token'] ?? ''),
            'unifonic', 'twilio' => new BspStub($driver),
            default => new FakeChannel,
        };
    }
}
