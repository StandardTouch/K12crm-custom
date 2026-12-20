<?php

namespace App\Services\Sis;

use App\Models\School;
use App\Models\Sis\ApiKey;
use App\Models\User;
use Illuminate\Support\Str;

/** Issues, finds and revokes the school's SIS API keys (SIS-21). */
class ApiKeys
{
    /** Creates a key for the school. Returns the plain key, which is never shown again. */
    public static function issue(School $school, string $name, ?User $by): array
    {
        Sis::assertEnabled($school);
        $plain = 'sis_'.Str::random(40);

        $key = ApiKey::create([
            'school_id' => $school->id,
            'name' => Str::limit($name, 80, ''),
            'key_hash' => hash('sha256', $plain),
            'last_four' => substr($plain, -4),
            'created_by' => $by?->id,
        ]);

        SisAudit::record('api_key.issue', $key, null, ['name' => $key->name], 'ui', $by);

        return ['key' => $key, 'plain' => $plain];
    }

    /** Finds the active key for a plain token. Null when unknown or revoked. */
    public static function find(string $plain): ?ApiKey
    {
        if ($plain === '') {
            return null;
        }

        // Looked up before any school is known, so the tenant scope is not applied here (no tenant set).
        return ApiKey::where('key_hash', hash('sha256', $plain))->whereNull('revoked_at')->first();
    }

    public static function revoke(ApiKey $key, ?User $by): void
    {
        $key->forceFill(['revoked_at' => now()])->save();
        SisAudit::record('api_key.revoke', $key, ['revoked_at' => null], ['revoked_at' => now()->toDateTimeString()], 'ui', $by);
    }
}

