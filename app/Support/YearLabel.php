<?php

namespace App\Support;

use App\Models\School;

/**
 * How a school writes an intake year. The stored value is always the calendar year the school year starts
 * in (2027); a school may choose to show it as "2027-2028".
 */
class YearLabel
{
    public const SINGLE = 'single';

    public const SPAN = 'span';

    public static function formatOf(?School $school): string
    {
        return $school?->setting('admissions.year_format') === self::SPAN ? self::SPAN : self::SINGLE;
    }

    /** @param  bool  $arabic  inside Arabic text the two years would otherwise be drawn the wrong way round */
    public static function format(int|string|null $year, ?School $school = null, bool $arabic = false): string
    {
        if (! $year) {
            return '';
        }
        if (self::formatOf($school ?? Tenant::school()) === self::SINGLE) {
            return (string) $year;
        }

        return ($arabic ? "\u{200E}" : '').$year.'-'.((int) $year + 1);
    }
}
