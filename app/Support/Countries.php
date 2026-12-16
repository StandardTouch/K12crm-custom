<?php

namespace App\Support;

/**
 * Gulf presets for a new school. The admin is asked for the country first; currency, VAT, time zone and
 * default language follow from it and can still be changed. Figures are defaults to confirm per school.
 */
class Countries
{
    /** code => [currency, VAT in basis points, time zone, default locale] */
    public const PRESETS = [
        'SA' => ['SAR', 1500, 'Asia/Riyadh', 'ar'],
        'AE' => ['AED', 500, 'Asia/Dubai', 'en'],
        'OM' => ['OMR', 500, 'Asia/Muscat', 'ar'],
        'BH' => ['BHD', 1000, 'Asia/Bahrain', 'ar'],
        'KW' => ['KWD', 0, 'Asia/Kuwait', 'ar'],
        'QA' => ['QAR', 0, 'Asia/Qatar', 'ar'],
    ];

    /** The four choices the form shows. "other" stands for the other Gulf countries and needs a sub-choice. */
    public const CHOICES = ['SA', 'AE', 'OM', 'other'];

    public const OTHER_GULF = ['BH', 'KW', 'QA'];

    public static function preset(string $code): array
    {
        [$currency, $vat, $tz, $locale] = self::PRESETS[$code];

        return ['country' => $code, 'currency' => $currency, 'vat' => $vat, 'timezone' => $tz, 'locale' => $locale];
    }

    /** Options for the form, with names in the current locale. */
    public static function options(): array
    {
        return collect(self::PRESETS)->map(fn ($_, $code) => [
            'code' => $code,
            'name' => __('countries.'.$code),
        ])->values()->all();
    }
}
