<?php

namespace App\Services\Integrations;

use App\Models\IntegrationSetting;
use App\Models\School;
use App\Services\AiSales\Hermes;
use App\Services\Integrations\Defaults;
use App\Services\Ai;

/**
 * One list of third-party connectors for the Integrations hub. Status is read from the settings that
 * already exist, so this adds no new storage. Each entry says where the connector is set up today.
 */
class Catalogue
{
    public const CONNECTED = 'connected';
    public const PARTIAL = 'partial';
    public const NOT_SET = 'not_set';
    public const NOT_BUILT = 'not_built';
    public const DISABLED = 'disabled';

    /** Group order on the page. */
    public const GROUPS = ['AI', 'Messaging', 'Email', 'Finance and systems', 'Admissions', 'Other'];

    /** @return array<int, array{key: string, name: string, group: string, where: string, status: string, detail: string}> */
    public static function forSchool(?School $school): array
    {
        return [
            self::hermes($school),
            self::openrouter($school),
            self::claude($school),
            self::whatsapp($school),
            self::sms($school),
            self::email($school),
            self::zoho(),
            self::erpnext($school),
            self::payments($school),
            self::telephony($school),
            self::calendar($school),
            self::leadAds($school),
            self::sis($school),
        ];
    }

    private static function driver(?School $school, string $service): string
    {
        if (! $school) {
            return 'null';
        }

        // Not scoped to the current school, so the platform view can read every school's settings.
        return (string) (IntegrationSetting::withoutGlobalScopes()->where('school_id', $school->id)->where('service', $service)->value('driver') ?? 'null');
    }

    private static function item(string $key, string $name, string $group, string $where, string $status, string $detail = ''): array
    {
        return compact('key', 'name', 'group', 'where', 'status', 'detail');
    }

    private static function hermes(?School $school): array
    {
        $connected = $school && Hermes::connected($school);

        return self::item('hermes', 'Hermes (AI sales engine)', 'AI', 'Settings > AI > Hermes',
            $connected ? self::CONNECTED : self::NOT_SET,
            $connected ? 'Base address and key are saved.' : 'Needs the Hermes address and keys from Standard Touch.');
    }

    private static function openrouter(?School $school): array
    {
        $has = $school && (filled($school->setting('ai_keys.openrouter')) || filled(\App\Services\Integrations\Defaults::effective($school, 'openrouter', 'api_key')));

        return self::item('openrouter', 'OpenRouter', 'AI', 'Settings > AI',
            $has ? self::CONNECTED : self::NOT_SET,
            $has ? 'The school has its own key.' : 'Add a key to route AI calls through OpenRouter.');
    }

    private static function claude(?School $school = null): array
    {
        $has = (bool) \App\Services\Ai::anthropicKey($school);
        $off = $school && ! Defaults::isEnabled($school, 'anthropic');

        return self::item('claude', 'Claude (Anthropic API)', 'AI', 'Settings > AI',
            $off ? self::DISABLED : ($has ? self::CONNECTED : self::NOT_SET),
            $has ? 'A server key is set.' : 'No server key is set.');
    }

    private static function whatsapp(?School $school): array
    {
        $driver = self::driver($school, 'whatsapp');

        return self::item('whatsapp', 'WhatsApp (Meta Cloud, Unifonic, Twilio)', 'Messaging', 'Settings > Integrations',
            $driver === 'null' ? self::NOT_SET : self::CONNECTED, 'Driver: '.$driver);
    }

    private static function sms(?School $school): array
    {
        $driver = self::driver($school, 'sms');
        $unifonicKey = $school && filled(Defaults::effective($school, 'unifonic', 'app_sid'));
        $status = $driver === 'null' && ! $unifonicKey ? self::NOT_SET : self::CONNECTED;

        if (! Defaults::isEnabled($school, 'unifonic')) {
            $status = self::DISABLED;
        }

        return self::item('sms', 'SMS (Unifonic)', 'Messaging', 'Settings > Integrations or Integrations hub',
            $status, $driver === 'null' ? ($unifonicKey ? 'Unifonic AppSid is set through the Integrations hub.' : 'Not set.') : 'Driver: '.$driver);
    }

    private static function email(?School $school): array
    {
        $driver = self::driver($school, 'email');

        return self::item('email', 'Email (SMTP, Google Workspace, Microsoft 365)', 'Email', 'Settings > Integrations',
            $driver === 'null' ? self::NOT_SET : self::CONNECTED, 'Driver: '.$driver);
    }

    private static function zoho(): array
    {
        return self::item('zoho', 'Zoho', 'Finance and systems', 'Not built yet',
            self::NOT_BUILT, 'Planned in piece 3 of the Integrations plan.');
    }

    private static function erpnext(?School $school): array
    {
        $driver = self::driver($school, 'erpnext');

        return self::item('erpnext', 'ERPNext', 'Finance and systems', 'Settings > Integrations',
            $driver === 'null' ? self::NOT_SET : self::CONNECTED, 'Driver: '.$driver);
    }

    private static function payments(?School $school): array
    {
        $driver = self::driver($school, 'payments');

        return self::item('payments', 'Online payments (HyperPay)', 'Finance and systems', 'Settings > Integrations',
            $driver === 'null' ? self::NOT_SET : self::CONNECTED, 'Driver: '.$driver);
    }

    private static function telephony(?School $school): array
    {
        $driver = self::driver($school, 'telephony');

        return self::item('telephony', 'Phone (ZIWO)', 'Other', 'Settings > Integrations',
            $driver === 'null' ? self::NOT_SET : self::CONNECTED, 'Driver: '.$driver);
    }

    private static function calendar(?School $school): array
    {
        $driver = self::driver($school, 'calendar');

        return self::item('calendar', 'Calendar (Google, Microsoft)', 'Other', 'Settings > Integrations',
            $driver === 'null' ? self::NOT_SET : self::CONNECTED, 'Driver: '.$driver);
    }

    private static function leadAds(?School $school): array
    {
        $driver = self::driver($school, 'lead_ads');

        return self::item('lead_ads', 'Lead ads (Meta, Google)', 'Admissions', 'Settings > Integrations',
            $driver === 'null' ? self::NOT_SET : self::CONNECTED, 'Driver: '.$driver);
    }

    private static function sis(?School $school): array
    {
        $driver = self::driver($school, 'sis');

        return self::item('sis', 'SIS export (CSV or webhook)', 'Other', 'Settings > Integrations',
            $driver === 'null' ? self::NOT_SET : self::CONNECTED, 'Driver: '.$driver);
    }
}
