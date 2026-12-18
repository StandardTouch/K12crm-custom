<?php

namespace App\Services;

use App\Models\Application;
use App\Models\IntegrationSetting;
use App\Models\SisSyncLog;
use App\Services\Connectors\ErpNext;
use App\Services\Connectors\SisWebhook;

/**
 * On Enrolled, sends the student to the school's systems and logs the result.
 * SIS drivers: fake (log only, default), csv (log only, the export file is the deliverable),
 * webhook (signed HTTP POST to the school's SIS). ERPNext is sent when its integration is connected.
 * Every attempt is logged with its status, so a failure can be retried from the sync log.
 */
class SisExport
{
    public static function run(Application $app): SisSyncLog
    {
        $setting = IntegrationSetting::where('service', 'sis')->first();
        $driver = $setting?->driver ?? 'fake';

        $payload = [
            'student' => ['name' => $app->student->fullName(), 'dob' => $app->student->date_of_birth?->format('Y-m-d')],
            'grade' => $app->grade->name,
            'campus' => $app->campus->name,
            'academic_year' => $app->academic_year,
            'application_ref' => $app->ref_no,
            'family' => $app->family->name,
        ];

        [$status, $error] = match ($driver) {
            'webhook' => self::webhook($setting, $payload),
            'csv', 'fake' => ['Success', null],
            default => ['Pending', null],
        };

        $log = SisSyncLog::create([
            'application_id' => $app->id,
            'target' => 'SIS ('.$driver.')',
            'status' => $status,
            'payload' => $payload + ($error ? ['error' => $error] : []),
        ]);

        $erp = IntegrationSetting::where('service', 'erpnext')->first();
        if ($erp && $erp->driver === 'erpnext') {
            $cfg = $erp->config ?? [];
            $res = ErpNext::pushStudent($cfg['url'] ?? '', $cfg['api_key'] ?? '', $cfg['api_secret'] ?? '', [
                'first_name' => $app->student->first_name, 'last_name' => $app->student->last_name,
                'date_of_birth' => $app->student->date_of_birth?->format('Y-m-d'),
            ]);
            SisSyncLog::create([
                'application_id' => $app->id, 'target' => 'ERPNext',
                'status' => $res['ok'] ? 'Success' : 'Failed',
                'payload' => ['erp_name' => $res['name'], 'error' => $res['error']],
            ]);
        }

        return $log;
    }

    /** @return array{0: string, 1: string|null} */
    private static function webhook(?IntegrationSetting $setting, array $payload): array
    {
        $cfg = $setting?->config ?? [];
        if (empty($cfg['url']) || empty($cfg['secret'])) {
            return ['Failed', 'sis_not_configured'];
        }
        $res = SisWebhook::send($cfg['url'], $cfg['secret'], $payload);

        return [$res['ok'] ? 'Success' : 'Failed', $res['error']];
    }
}
