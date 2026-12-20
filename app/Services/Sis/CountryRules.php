<?php

namespace App\Services\Sis;

use App\Models\School;

/**
 * Per-country rules for the SIS: working week, currency, authorities, ID types and ID checks.
 * Authority formats are not verified with the authorities yet; the UI says so next to every authority.
 */
class CountryRules
{
    /** ISO weekdays: 1 = Monday ... 7 = Sunday. */
    private const SUN_THU = [1, 2, 3, 4, 7];

    private const MON_FRI = [1, 2, 3, 4, 5];

    private const PROFILES = [
        'SA' => ['working_days' => self::SUN_THU, 'currency' => 'SAR', 'authorities' => ['noor', 'madares', 'other'], 'id_types' => ['national', 'iqama', 'passport']],
        'AE' => ['working_days' => self::MON_FRI, 'currency' => 'AED', 'authorities' => ['khda', 'adek_esis', 'other'], 'id_types' => ['emirates_id', 'passport']],
        'OM' => ['working_days' => self::SUN_THU, 'currency' => 'OMR', 'authorities' => ['oman_portal', 'other'], 'id_types' => ['civil', 'passport']],
        'QA' => ['working_days' => self::SUN_THU, 'currency' => 'QAR', 'authorities' => ['other'], 'id_types' => ['qid', 'passport']],
        'BH' => ['working_days' => self::SUN_THU, 'currency' => 'BHD', 'authorities' => ['other'], 'id_types' => ['cpr', 'passport']],
        'KW' => ['working_days' => self::SUN_THU, 'currency' => 'KWD', 'authorities' => ['other'], 'id_types' => ['civil', 'passport']],
    ];

    /** Validation per country and ID type. Values are checked after spaces and dashes are removed. */
    private const ID_RULES = [
        'SA' => ['national' => '/^1\d{9}$/', 'iqama' => '/^2\d{9}$/', 'passport' => '/^[A-Z0-9]{5,20}$/'],
        'AE' => ['emirates_id' => '/^784\d{12}$/', 'passport' => '/^[A-Z0-9]{5,20}$/'],
        'OM' => ['civil' => '/^\d{8,9}$/', 'passport' => '/^[A-Z0-9]{5,20}$/'],
        'QA' => ['qid' => '/^\d{11}$/', 'passport' => '/^[A-Z0-9]{5,20}$/'],
        'BH' => ['cpr' => '/^\d{9}$/', 'passport' => '/^[A-Z0-9]{5,20}$/'],
        'KW' => ['civil' => '/^\d{12}$/', 'passport' => '/^[A-Z0-9]{5,20}$/'],
    ];

    /** @return list<string> the country codes this app knows */
    public static function countries(): array
    {
        return array_keys(self::PROFILES);
    }

    public static function known(string $country): bool
    {
        return isset(self::PROFILES[strtoupper($country)]);
    }

    /** ISO weekdays (1 Monday to 7 Sunday) of the default working week. */
    public static function workingDays(string $country): array
    {
        return self::PROFILES[strtoupper($country)]['working_days'] ?? self::SUN_THU;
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
        return self::PROFILES[strtoupper($country)]['currency'] ?? null;
    }

    /** @return list<string> authority codes for the country (noor, madares, khda, adek_esis, oman_portal, other) */
    public static function authorities(string $country): array
    {
        return self::PROFILES[strtoupper($country)]['authorities'] ?? [];
    }

    /** @return list<string> ID types a school in this country may record */
    public static function idTypes(string $country): array
    {
        return self::PROFILES[strtoupper($country)]['id_types'] ?? [];
    }

    /** Checks an ID number for a country and ID type. Unknown countries and types fail. */
    public static function validateId(string $country, string $idType, string $value): bool
    {
        $country = strtoupper($country);
        $pattern = self::ID_RULES[$country][$idType] ?? null;
        if ($pattern === null) {
            return false;
        }

        $normal = preg_replace('/[\s-]+/', '', trim($value)) ?? '';

        return preg_match($pattern, strtoupper($normal)) === 1;
    }
}
