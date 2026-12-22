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

        return self::item('hermes', __('integrations_hub.names.hermes'), 'AI', __('integrations_hub.where.platform_hermes'),
            $connected ? self::CONNECTED : self::NOT_SET,
            $connected ? __('integrations_hub.details.hermes_saved') : __('integrations_hub.details.hermes_needed'));
    }

    private static function openrouter(?School $school): array
    {
        $has = $school && (filled($school->setting('ai_keys.openrouter')) || filled(\App\Services\Integrations\Defaults::effective($school, 'openrouter', 'api_key')));

        return self::item('openrouter', __('integrations_hub.names.openrouter'), 'AI', __('integrations_hub.where.ai'),
            $has ? self::CONNECTED : self::NOT_SET,
            $has ? __('integrations_hub.details.own_key') : __('integrations_hub.details.add_openrouter'));
    }

    private static function claude(?School $school = null): array
    {
        $has = (bool) \App\Services\Ai::anthropicKey($school);
        $off = $school && ! Defaults::isEnabled($school, 'anthropic');

        return self::item('claude', __('integrations_hub.names.anthropic'), 'AI', __('integrations_hub.where.ai'),
            $off ? self::DISABLED : ($has ? self::CONNECTED : self::NOT_SET),
            $has ? __('integrations_hub.details.server_key') : __('integrations_hub.details.no_server_key'));
    }

    private static function whatsapp(?School $school): array
    {
        $driver = self::driver($school, 'whatsapp');

        return self::item('whatsapp', __('integrations_hub.names.whatsapp'), 'Messaging', __('integrations_hub.where.channels'),
            $driver === 'null' ? self::NOT_SET : self::CONNECTED, __('integrations_hub.details.driver', ['driver' => $driver]));
    }

    private static function sms(?School $school): array
    {
        $driver = self::driver($school, 'sms');
        $unifonicKey = $school && filled(Defaults::effective($school, 'unifonic', 'app_sid'));
        $status = $driver === 'null' && ! $unifonicKey ? self::NOT_SET : self::CONNECTED;

        if (! Defaults::isEnabled($school, 'unifonic')) {
            $status = self::DISABLED;
        }

        return self::item('sms', __('integrations_hub.names.unifonic'), 'Messaging', __('integrations_hub.where.channels_or_hub'),
            $status, $driver === 'null' ? ($unifonicKey ? __('integrations_hub.details.unifonic_hub') : __('integrations_hub.details.not_set')) : __('integrations_hub.details.driver', ['driver' => $driver]));
    }

    private static function email(?School $school): array
    {
        $driver = self::driver($school, 'email');

        return self::item('email', __('integrations_hub.names.email'), 'Email', __('integrations_hub.where.channels'),
            $driver === 'null' ? self::NOT_SET : self::CONNECTED, __('integrations_hub.details.driver', ['driver' => $driver]));
    }

    private static function zoho(): array
    {
        return self::item('zoho', __('integrations_hub.names.zoho'), 'Finance and systems', __('integrations_hub.where.not_built'),
            self::NOT_BUILT, __('integrations_hub.details.planned'));
    }

    private static function erpnext(?School $school): array
    {
        $driver = self::driver($school, 'erpnext');

        return self::item('erpnext', __('integrations_hub.names.erpnext'), 'Finance and systems', __('integrations_hub.where.channels'),
            $driver === 'null' ? self::NOT_SET : self::CONNECTED, __('integrations_hub.details.driver', ['driver' => $driver]));
    }

    private static function payments(?School $school): array
    {
        $driver = self::driver($school, 'payments');

        return self::item('payments', __('integrations_hub.names.payments'), 'Finance and systems', __('integrations_hub.where.channels'),
            $driver === 'null' ? self::NOT_SET : self::CONNECTED, __('integrations_hub.details.driver', ['driver' => $driver]));
    }

    private static function telephony(?School $school): array
    {
        $driver = self::driver($school, 'telephony');

        return self::item('telephony', __('integrations_hub.names.telephony'), 'Other', __('integrations_hub.where.channels'),
            $driver === 'null' ? self::NOT_SET : self::CONNECTED, __('integrations_hub.details.driver', ['driver' => $driver]));
    }

    private static function calendar(?School $school): array
    {
        $driver = self::driver($school, 'calendar');

        return self::item('calendar', __('integrations_hub.names.calendar'), 'Other', __('integrations_hub.where.channels'),
            $driver === 'null' ? self::NOT_SET : self::CONNECTED, __('integrations_hub.details.driver', ['driver' => $driver]));
    }

    private static function leadAds(?School $school): array
    {
        $driver = self::driver($school, 'lead_ads');

        return self::item('lead_ads', __('integrations_hub.names.lead_ads'), 'Admissions', __('integrations_hub.where.channels'),
            $driver === 'null' ? self::NOT_SET : self::CONNECTED, __('integrations_hub.details.driver', ['driver' => $driver]));
    }

    private static function sis(?School $school): array
    {
        $driver = self::driver($school, 'sis');

        return self::item('sis', __('integrations_hub.names.sis'), 'Other', __('integrations_hub.where.channels'),
            $driver === 'null' ? self::NOT_SET : self::CONNECTED, __('integrations_hub.details.driver', ['driver' => $driver]));
    }
}
