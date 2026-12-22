<?php

namespace App\Services\Sis;

use App\Models\Sis\DigitalId;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use App\Support\Tenant;
use Illuminate\Support\Str;

/**
 * Digital IDs (SIS-38) for students and staff. Each issue makes a new version and revokes the old card.
 * The card carries a QR code that opens the verification page: it shows valid or revoked, the holder's name, the school
 * and the version. The link carries the school slug and an HMAC, so a made-up token is not accepted. The verifier's
 * lookup runs inside the school named in the link (the tenant is set first), so the global school scope stays on.
 */
class DigitalIds
{
    public const HOLDER_TYPES = ['student', 'staff'];

    public static function issue(string $holderType, int $holderId, User $by): DigitalId
    {
        Sis::assertEnabled();
        abort_unless(in_array($holderType, self::HOLDER_TYPES, true), 422);
        $holder = self::holderModel($holderType, $holderId);

        return DB::transaction(function () use ($holderType, $holderId, $holder, $by) {
            DigitalId::where('holder_type', $holderType)->where('holder_id', $holderId)->where('status', 'active')
                ->update(['status' => 'revoked', 'revoked_at' => now()]);
            $version = (int) DigitalId::where('holder_type', $holderType)->where('holder_id', $holderId)->max('version') + 1;
            $id = DigitalId::create([
                'holder_type' => $holderType, 'holder_id' => $holderId, 'version' => $version, 'token' => Str::random(40),
                'status' => 'active', 'issued_at' => now(), 'issued_by' => $by->id,
            ]);
            SisAudit::record('digital_id.issue', $holder, null, ['digital_id' => $id->id, 'version' => $version], 'ui', $by);

            return $id;
        });
    }

    public static function revoke(DigitalId $id, User $by): void
    {
        if ($id->status === 'revoked') {
            return;
        }
        $id->forceFill(['status' => 'revoked', 'revoked_at' => now()])->save();
        SisAudit::record('digital_id.revoke', self::holderModel($id->holder_type, (int) $id->holder_id), null, ['digital_id' => $id->id, 'version' => $id->version], 'ui', $by);
    }

    /** The active card for a holder, or null. */
    public static function activeFor(string $holderType, int $holderId): ?DigitalId
    {
        return DigitalId::where('holder_type', $holderType)->where('holder_id', $holderId)->where('status', 'active')->first();
    }

    public static function holderName(DigitalId $id): string
    {
        $holder = self::holderModel($id->holder_type, (int) $id->holder_id);

        return $holder instanceof Student ? $holder->fullName() : (string) $holder?->name;
    }

    /** Absolute address the QR code points to. */
    public static function verifyUrl(DigitalId $id): string
    {
        return route('student.verify', ['token' => $id->token, 'school' => $id->school->slug, 's' => self::signature($id)]);
    }

    /**
     * Looks a card up by token from anywhere (the verifier is not logged in). Returns a small array, never personal data
     * beyond the name, school and version.
     *
     * @return array{state: string, name: ?string, school: ?string, version: ?int}
     */
    public static function verify(string $token, ?string $signature): array
    {
        $id = DigitalId::where('token', $token)->first();
        if (! $id || ! is_string($signature) || ! hash_equals(self::signature($id), $signature)) {
            return self::unknown();
        }

        return [
            'state' => $id->status === 'active' ? 'valid' : 'revoked',
            'name' => self::holderName($id),
            'school' => Tenant::school()?->name,
            'version' => (int) $id->version,
        ];
    }

    /** @return array{state: string, name: ?string, school: ?string, version: ?int} */
    public static function unknown(): array
    {
        return ['state' => 'unknown', 'name' => null, 'school' => null, 'version' => null];
    }

    private static function signature(DigitalId $id): string
    {
        return substr(hash_hmac('sha256', "id|{$id->school_id}|{$id->token}|{$id->version}", (string) config('app.key')), 0, 24);
    }

    private static function holderModel(string $type, int $id): ?Model
    {
        return $type === 'student' ? Student::findOrFail($id) : User::findOrFail($id);
    }
}
