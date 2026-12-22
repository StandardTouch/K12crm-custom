<?php

namespace App\Support;

/**
 * Money is stored in minor units. How many decimal places a currency has depends on the currency:
 * Saudi riyal, UAE dirham and Qatari riyal use 2; Omani rial, Bahraini dinar and Kuwaiti dinar use 3.
 */
class Money
{
    /** Currencies with three decimal places. Everything else in the Gulf uses two. */
    public const THREE_DECIMALS = ['OMR', 'BHD', 'KWD'];

    public static function decimals(string $currency): int
    {
        return in_array(strtoupper($currency), self::THREE_DECIMALS, true) ? 3 : 2;
    }

    /** Validation rule that caps the decimal places a typed amount may have for this currency. */
    public static function rule(string $currency): string
    {
        return 'decimal:0,'.self::decimals($currency);
    }

    public static function factor(string $currency): int
    {
        return 10 ** self::decimals($currency);
    }

    /** Converts an amount typed in major units (for example 12.500 OMR) to minor units. */
    public static function toMinor(float|string $amount, string $currency): int
    {
        return (int) round((float) $amount * self::factor($currency));
    }

    public static function format(int $minor, string $currency): string
    {
        $decimals = self::decimals($currency);

        return strtoupper($currency).' '.number_format($minor / self::factor($currency), $decimals);
    }
}
