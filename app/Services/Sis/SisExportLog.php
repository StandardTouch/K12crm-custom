<?php

namespace App\Services\Sis;

use App\Models\Sis\AuditLog;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Str;

/**
 * Every SIS export writes one audit row with the reason the user gave (SIS-20). Exports are restricted, so the
 * reason is required and kept with the file's name, the rows counted and who asked.
 */
class SisExportLog
{
    /** @param  array<string, mixed>  $meta */
    public static function record(string $what, string $reason, int $rows, array $meta, ?User $by): AuditLog
    {
        Sis::assertEnabled();

        return AuditLog::create([
            'school_id' => Tenant::id(),
            'user_id' => $by?->id,
            'source' => 'ui',
            'action' => 'export.'.Str::limit($what, 40, ''),
            'subject_type' => null,
            'subject_id' => null,
            'before' => null,
            'after' => ['rows' => $rows] + $meta,
            'reason' => Str::limit($reason, 300, ''),
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
