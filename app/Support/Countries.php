<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Gulf presets for a new school. The admin is asked for the country first; currency, VAT, time zone and
 * default language follow from it and can still be changed. Figures are defaults to confirm per school.
 */
class Countries
{
    /** The four choices the form shows. "other" stands for the other Gulf countries and needs a sub-choice. */
    public const CHOICES = ['SA', 'AE', 'OM', 'other'];

    public const OTHER_GULF = ['BH', 'KW', 'QA'];

    /** Every country pack from config/countries.php. */
    public static function all(): array
    {
        $countries = config('countries');

        return is_array($countries) ? $countries : [];
    }

    public static function codes(): array
    {
        return array_keys(self::all());
    }

    public static function pack(?string $code): ?array
    {
        $code = strtoupper(trim((string) $code));

        return $code === '' ? null : (self::all()[$code] ?? null);
    }

    public static function preset(string $code): array
    {
        $pack = self::pack($code);

        return [
            'country' => $code,
            'currency' => $pack['currency'],
            'decimals' => Money::decimals($pack['currency']),
            'vat' => $pack['vat_basis_points'],
            'vat_percent' => $pack['vat_basis_points'] / 100,
            'vat_options' => $pack['vat_options'],
            'timezone' => $pack['timezone'],
            'locale' => $pack['locale'],
        ];
    }

    /** The currencies a school may use. */
    public static function currencies(): array
    {
        return array_values(array_unique(array_column(self::all(), 'currency')));
    }

    /** Options for the form, with names in the current locale. */
    public static function options(): array
    {
        return collect(self::codes())->map(fn ($code) => [
            'code' => $code,
            'name' => __('countries.'.$code),
        ])->values()->all();
    }

    /** Weekend day codes (sun..sat). */
    public static function weekend(?string $code): array
    {
        return self::pack($code)['weekend'] ?? ['fri', 'sat'];
    }

    public static function regulator(?string $code): ?string
    {
        return self::pack($code)['regulator'] ?? null;
    }

    public static function documents(?string $code): array
    {
        return self::pack($code)['documents'] ?? self::all()['AE']['documents'] ?? [];
    }

    public static function checklistKeys(?string $code): array
    {
        return array_column(self::documents($code), 'key');
    }

    public static function documentLabel(string $key, ?string $code, ?string $locale = null): string
    {
        if ($key === 'id_card') {
            return __('country_pack.id_card.'.self::labelKey($code), [], $locale);
        }

        return __('country_pack.documents.'.$key, [], $locale);
    }

    public static function idFieldLabel(?string $code, ?string $locale = null): string
    {
        return __('country_pack.id_field.'.self::labelKey($code), [], $locale);
    }

    private static function labelKey(?string $code): string
    {
        return self::pack($code) ? strtoupper(trim((string) $code)) : 'default';
    }

    /** @return list<array{code: string, dial: string, example: string}> */
    public static function phoneOptions(): array
    {
        return collect(self::all())->map(fn ($p, $code) => [
            'code' => $code,
            'dial' => $p['phone']['dial_code'],
            'example' => $p['phone']['example'],
        ])->values()->all();
    }

    /** The next academic year that has not started yet, from the country's term dates, or null. */
    public static function termPreset(?string $code, ?CarbonInterface $today = null): ?array
    {
        $terms = self::pack($code)['term_preset']['terms'] ?? null;
        if (! $terms) {
            return null;
        }
        $today ??= Carbon::today();
        [$startMonth, $startDay] = array_map('intval', explode('-', $terms[0][0]));
        $year = $today->year;
        if ($today->gte(Carbon::create($year, $startMonth, $startDay))) {
            $year++;
        }
        $date = function (string $md) use ($year, $startMonth) {
            [$month, $day] = array_map('intval', explode('-', $md));

            return Carbon::create($month >= $startMonth ? $year : $year + 1, $month, $day)->toDateString();
        };
        $list = [];
        foreach ($terms as $i => [$start, $end]) {
            $list[] = ['name' => __('country_pack.term_name', ['n' => $i + 1]), 'starts_on' => $date($start), 'ends_on' => $date($end), 'grading_periods' => []];
        }

        return [
            'name' => $year.'-'.($year + 1),
            'starts_on' => $list[0]['starts_on'],
            'ends_on' => $list[array_key_last($list)]['ends_on'],
            'terms' => $list,
        ];
    }
}
