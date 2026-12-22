<?php

namespace App\Services\Sis;

use App\Models\School;
use App\Models\Sis\AuthorityProfile;
use App\Support\Countries;

/**
 * Per-country rules for the SIS: working week, currency, authorities, ID types and ID checks.
 * Authority formats are not verified with the authorities yet; the UI says so next to every authority.
 */
class CountryRules
{
    /** ISO weekdays: 1 = Monday ... 7 = Sunday. */
    private const SUN_THU = [1, 2, 3, 4, 7];

    private static function profile(string $country): ?array
    {
        return Countries::pack($country);
    }

    /** @return list<string> the country codes this app knows */
    public static function countries(): array
    {
        return Countries::codes();
    }

    public static function known(string $country): bool
    {
        return self::profile($country) !== null;
    }

    /** ISO weekdays (1 Monday to 7 Sunday) of the default working week. */
    public static function workingDays(string $country): array
    {
        return self::profile($country)['working_days'] ?? self::SUN_THU;
    }

    /** The working week of a school: the school setting sis.working_days, else the country default. */
    public static function workingDaysFor(?School $school): array
    {
        $saved = $school?->setting('sis.working_days');
        if (is_array($saved) && $saved !== []) {
            return self::normaliseDays($saved);
        }

        return self::workingDays($school?->country ?? 'AE');
    }

    /** Sorted, unique ISO weekdays between 1 and 7. */
    public static function normaliseDays(array $days): array
    {
        $days = array_values(array_unique(array_map('intval', $days)));
        $days = array_values(array_filter($days, fn (int $d) => $d >= 1 && $d <= 7));
        sort($days);

        return $days;
    }

    public static function currency(string $country): ?string
    {
        return self::profile($country)['currency'] ?? null;
    }

    /** @return list<string> authority codes for the country (noor, madares, khda, adek_esis, oman_portal, other) */
    public static function authorities(string $country): array
    {
        return self::profile($country)['authorities'] ?? [];
    }

    /**
     * Authorities a school's registrar may file with: the country's list, narrowed to the school's active
     * authority profiles when it has any. Uses the current tenant's profiles.
     */
    public static function registrarAuthorities(?School $school): array
    {
        $allowed = self::authorities((string) $school?->country) ?: ['other'];
        $active = AuthorityProfile::where('is_active', true)->pluck('authority')->unique()->intersect($allowed)->values()->all();

        return $active ?: array_values($allowed);
    }

    /** @return list<string> ID types a school in this country may record */
    public static function idTypes(string $country): array
    {
        return self::profile($country)['id_types'] ?? [];
    }

    /** Checks an ID number for a country and ID type. Unknown countries and types fail. */
    public static function validateId(string $country, string $idType, string $value): bool
    {
        $pattern = self::profile($country)['id_rules'][$idType] ?? null;
        if ($pattern === null) {
            return false;
        }

        $normal = preg_replace('/[\s-]+/', '', trim($value)) ?? '';

        return preg_match($pattern, strtoupper($normal)) === 1;
    }
}
