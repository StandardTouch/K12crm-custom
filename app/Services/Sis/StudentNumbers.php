<?php

namespace App\Services\Sis;

use App\Models\School;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Permanent student numbers, {prefix}{YY}{00001}. The prefix is the school setting sis.student_no_prefix,
 * else the uppercase initials of the school name (at most 4 letters). The counter lives in the existing
 * sequences table under type sis_stu, and the row is locked while it is read and written.
 */
class StudentNumbers
{
    public static function prefix(?School $school = null): string
    {
        $school ??= Tenant::school();
        $configured = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $school?->setting('sis.student_no_prefix', '')));
        if ($configured !== '') {
            return substr($configured, 0, 4);
        }

        $words = preg_split('/[^A-Za-z0-9]+/', (string) $school?->name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = implode('', array_map(fn (string $w) => strtoupper($w[0]), $words));

        return substr($initials !== '' ? $initials : 'SCH', 0, 4);
    }

    public static function next(?School $school = null): string
    {
        $school ??= Tenant::school();
        $schoolId = $school->id;
        $prefix = self::prefix($school);

        return DB::transaction(function () use ($schoolId, $prefix) {
            DB::table('sequences')->insertOrIgnore(['school_id' => $schoolId, 'type' => 'sis_stu', 'last_value' => 0]);
            $row = DB::table('sequences')->where('school_id', $schoolId)->where('type', 'sis_stu')->lockForUpdate()->first();
            $value = $row->last_value + 1;
            DB::table('sequences')->where('id', $row->id)->update(['last_value' => $value]);

            return sprintf('%s%s%05d', $prefix, now()->format('y'), $value);
        });
    }
}
