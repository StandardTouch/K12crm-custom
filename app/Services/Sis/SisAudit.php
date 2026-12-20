<?php

namespace App\Services\Sis;

use App\Models\School;
use App\Models\Sis\AuditLog;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Writes one row to sis_audit_logs for an important SIS write. The actor and IP come from the request
 * when there is one. The school comes from the subject (a School, or any model with school_id), else the tenant.
 */
class SisAudit
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public static function record(string $action, ?Model $subject, ?array $before, ?array $after, string $source = 'ui', ?User $actor = null): AuditLog
    {
        $request = app()->bound('request') ? request() : null;
        $actor ??= auth('web')->user();

        $schoolId = $subject instanceof School ? $subject->getKey() : ($subject?->getAttribute('school_id') ?? Tenant::id());
        if ($schoolId === null) {
            throw new InvalidArgumentException('SisAudit needs a school for the audit row.');
        }

        return AuditLog::create([
            'school_id' => $schoolId,
            'user_id' => $actor?->id,
            'source' => $source,
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'before' => $before,
            'after' => $after,
            'ip' => $request?->ip(),
            'created_at' => now(),
        ]);
    }
}
