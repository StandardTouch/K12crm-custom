<?php

namespace App\Services;

use App\Models\ContactPreference;
use App\Support\Tenant;

/**
 * Creates leads from connectors, imports and calls. Silent by design: no acknowledgement
 * message and no workflows fire, so a bulk import cannot email or WhatsApp hundreds of parents.
 * A matching phone or email is a duplicate only when the child also matches; a different child is a new lead in the same family.
 */
class LeadIntake
{
    /** @return array{inquiry: \App\Models\Inquiry|null, duplicate: bool, skipped: string|null} */
    public static function create(array $candidate, string $source): array
    {
        $phone = self::normalisePhone($candidate['phone'] ?? null);
        $data = array_merge($candidate, ['phone' => $phone]);

        if ($phone && self::optedOut($phone)) {
            return ['inquiry' => null, 'duplicate' => false, 'skipped' => 'opted_out'];
        }

        $result = Inquiries::create($data, $source, null, ['silent' => true]);

        return ['inquiry' => $result['inquiry'], 'duplicate' => $result['duplicate'], 'skipped' => null];
    }

    /** Saudi and UAE numbers to digits with a country code. Returns null for anything that is not a plausible number. */
    public static function normalisePhone(?string $raw): ?string
    {
        if (!$raw) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $raw);
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '05') && strlen($digits) === 10) {
            $digits = '966'.substr($digits, 1);   // Saudi mobile written locally
        } elseif (str_starts_with($digits, '0') && strlen($digits) === 10) {
            $digits = '971'.substr($digits, 1);   // UAE mobile written locally
        }

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? '+'.$digits : null;
    }

    private static function optedOut(string $phone): bool
    {
        return ContactPreference::where('school_id', Tenant::id())
            ->where('contact', $phone)->whereIn('channel', ['all', 'whatsapp'])->exists();
    }
}
