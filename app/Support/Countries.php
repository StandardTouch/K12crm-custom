<?php

namespace App\Support;

/**
 * Gulf presets for a new school. The admin is asked for the country first; currency, VAT, time zone and
 * default language follow from it and can still be changed. Figures are defaults to confirm per school.
 */
class Countries
{
    /**
     * code => [currency, default VAT in basis points, time zone, default locale, VAT options in percent].
     * The first VAT option is the default. Admins can type another rate when they create the school.
     */
    public const PRESETS = [
        'SA' => ['SAR', 1500, 'Asia/Riyadh', 'ar', [15, 0]],
        'AE' => ['AED', 500, 'Asia/Dubai', 'en', [5, 0]],
        'OM' => ['OMR', 500, 'Asia/Muscat', 'ar', [5, 0]],
        'BH' => ['BHD', 1000, 'Asia/Bahrain', 'ar', [10, 0]],
        'KW' => ['KWD', 0, 'Asia/Kuwait', 'ar', [0]],
        'QA' => ['QAR', 0, 'Asia/Qatar', 'ar', [0]],
    ];

    /** The four choices the form shows. "other" stands for the other Gulf countries and needs a sub-choice. */
    public const CHOICES = ['SA', 'AE', 'OM', 'other'];

    public const OTHER_GULF = ['BH', 'KW', 'QA'];

    public static function preset(string $code): array
    {
        [$currency, $vat, $tz, $locale, $vatOptions] = self::PRESETS[$code];

        return [
            'country' => $code,
            'currency' => $currency,
            'decimals' => Money::decimals($currency),
            'vat' => $vat,
            'vat_percent' => $vat / 100,
            'vat_options' => $vatOptions,
            'timezone' => $tz,
            'locale' => $locale,
        ];
    }

    /** The currencies a school may use. */
    public static function currencies(): array
    {
        return array_values(array_unique(array_column(self::PRESETS, 0)));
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
