<?php

namespace App\Support;

/** Phone numbers as E.164, read with the rules of the school's country. */
class Phone
{
    /** Returns "+" and digits, or null when the number does not make sense. The order of the rules matters. */
    public static function normalise(?string $raw, ?string $country): ?string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }
        $international = str_starts_with($raw, '+');
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
            $international = true;
        }
        if ($international) {
            return strlen($digits) >= 8 && strlen($digits) <= 15 ? '+'.$digits : null;
        }

        // A Gulf country code written without "+".
        foreach (Countries::all() as $pack) {
            $dial = $pack['phone']['dial_code'];
            if (str_starts_with($digits, $dial) && in_array(strlen($digits) - strlen($dial), $pack['phone']['national_lengths'], true)) {
                return '+'.$digits;
            }
        }

        // A local number of the school's country.
        if ($pack = Countries::pack($country)) {
            $phone = $pack['phone'];
            $national = $digits;
            if ($phone['trunk_prefix'] !== null && str_starts_with($national, $phone['trunk_prefix'])) {
                $national = substr($national, strlen($phone['trunk_prefix']));
            }
            if (in_array(strlen($national), $phone['national_lengths'], true)) {
                return '+'.$phone['dial_code'].$national;
            }
        }

        // Foreign numbers written without "+", such as WhatsApp ids.
        if (strlen($digits) >= 11 && strlen($digits) <= 15 && ! str_starts_with($digits, '0')) {
            return '+'.$digits;
        }

        return null;
    }

    public static function isMobile(?string $e164): bool
    {
        $digits = ltrim((string) $e164, '+');
        foreach (Countries::all() as $pack) {
            $dial = $pack['phone']['dial_code'];
            if (str_starts_with($digits, $dial)) {
                return preg_match($pack['phone']['mobile_pattern'], substr($digits, strlen($dial))) === 1;
            }
        }

        return false;
    }
}
