<?php

namespace App\Services;

use App\Models\Application;
use App\Models\IntegrationSetting;
use App\Models\SisSyncLog;

/**
 * On Enrolled, writes the SIS payload to the sync log. In the demo the driver is
 * fake, so nothing leaves the system; the log shows what the real export would send.
 */
class SisExport
{
    public static function run(Application $app): SisSyncLog
    {
        $driver = IntegrationSetting::where('service', 'sis')->value('driver') ?? 'fake';

        $payload = [
            'student' => ['name' => $app->student->fullName(), 'dob' => $app->student->date_of_birth?->format('Y-m-d')],
            'grade' => $app->grade->name,
            'campus' => $app->campus->name,
            'academic_year' => $app->academic_year,
            'application_ref' => $app->ref_no,
            'family' => $app->family->name,
        ];

        return SisSyncLog::create([
            'application_id' => $app->id,
            'target' => 'SIS ('.$driver.')',
            'status' => $driver === 'null' ? 'Pending' : 'Success',
            'payload' => $payload,
        ]);
    }
}
