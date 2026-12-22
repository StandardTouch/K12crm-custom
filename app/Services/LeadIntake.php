<?php

namespace App\Services;

use App\Models\ContactPreference;
use App\Support\Phone;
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

    /** E.164 using the school's country (the current school unless given). Null when it is not a plausible number. */
    public static function normalisePhone(?string $raw, ?string $country = null): ?string
    {
        return Phone::normalise($raw, $country ?? Tenant::school()?->country);
    }

    private static function optedOut(string $phone): bool
    {
        return ContactPreference::where('school_id', Tenant::id())
            ->where('contact', $phone)->whereIn('channel', ['all', 'whatsapp'])->exists();
    }
}
