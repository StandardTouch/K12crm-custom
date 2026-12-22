<?php

namespace App\Services\Payments;

use App\Models\IntegrationSetting;
use App\Models\School;
use App\Support\Tenant;

/** Which card driver a parent sees. fake only in a demo school; hyperpay only with keys saved; everything else is null (Configuration pending). */
class PaymentGateway
{
    public static function driver(?School $school = null): string
    {
        $school ??= Tenant::school();
        $setting = IntegrationSetting::where('service', 'payments')->first();
        $driver = $setting?->driver ?? ($school?->is_demo ? 'fake' : 'null');

        if ($driver === 'hyperpay') {
            $cfg = $setting?->config ?? [];

            return filled($cfg['entity_id'] ?? null) && filled($cfg['access_token'] ?? null) ? 'hyperpay' : 'null';
        }

        return ($driver === 'fake' && $school?->is_demo) ? 'fake' : 'null';
    }

    /** Where card refunds go. No driver set up means "Configuration pending". */
    public static function refunder(): RefundGateway
    {
        return match (self::driver()) {
            'hyperpay' => new HyperPayRefundGateway(self::hyperPay()),
            'fake' => new FakeRefundGateway(),
            default => new NullRefundGateway(),
        };
    }

    public static function hyperPay(): HyperPay
    {
        return HyperPay::fromConfig(IntegrationSetting::where('service', 'payments')->first()?->config ?? []);
    }
}
