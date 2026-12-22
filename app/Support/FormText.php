<?php

namespace App\Support;

/** Display text of a form schema in the current language. Stored answers stay the English values. */
final class FormText
{
    public static function label(array $field): string
    {
        return self::pick($field['label_ar'] ?? null, $field['label'] ?? ($field['key'] ?? ''));
    }

    public static function stepTitle(array $step): string
    {
        return self::pick($step['title_ar'] ?? null, $step['title'] ?? '');
    }

    private static function pick(mixed $ar, string $en): string
    {
        return app()->getLocale() === 'ar' && is_string($ar) && trim($ar) !== '' ? $ar : $en;
    }
}
