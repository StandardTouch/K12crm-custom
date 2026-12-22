<?php

namespace App\Services;

use App\Models\IntegrationSetting;
use App\Models\School;
use App\Services\Sis\Sis;

/** What is really switched on for a school. Read from existing settings only; nothing is stored here. */
class SchoolFeatures
{
    /** Drivers that mean a real provider is set up. 'fake' and 'null' do not count. */
    private const REAL_DRIVERS = [
        'whatsapp' => ['meta_cloud', 'unifonic', 'twilio'],
        'sms' => ['unifonic'],
        'email' => ['google', 'microsoft', 'smtp'],
        'telephony' => ['ziwo'],
        'payments' => ['hyperpay'],
    ];

    /** @return array<int, array{key: string, on: bool, href: ?string}> */
    public static function summary(School $school): array
    {
        $drivers = IntegrationSetting::pluck('driver', 'service');
        $item = fn (string $key, bool $on, ?string $href = null) => ['key' => $key, 'on' => $on, 'href' => $href];

        $out = [
            $item('crm', (bool) $school->crm_enabled),
            $item('sis', Sis::enabled($school)),
            $item('ai_engine', (bool) Ai::aiSettings($school)['enabled'], '/settings/ai'),
            $item('ai_assistant', Ai::feature('kb_assistant', $school), '/settings/ai'),
            $item('ai_autopilot', Ai::feature('autopilot', $school), '/settings/ai'),
        ];
        foreach (self::REAL_DRIVERS as $service => $real) {
            $out[] = $item($service, in_array($drivers[$service] ?? 'null', $real, true), '/settings/setup?step=integrations');
        }

        return $out;
    }
}
