<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a campus or grade is used anywhere. Tables are found at run time, so a new table with
 * campus_id or grade_id is covered without touching this class. The caller passes an id that was
 * already resolved through the school scope.
 */
class InUse
{
    /** Staff-to-campus pivot: it cascades with the campus and does not count as use. */
    private const IGNORED = ['campus_user'];

    public static function tablesWith(string $column): array
    {
        return collect(Schema::getTables())
            ->pluck('name')
            ->unique()
            ->reject(fn (string $t) => in_array($t, self::IGNORED, true))
            ->filter(fn (string $t) => Schema::hasColumn($t, $column))
            ->values()->all();
    }

    public static function campus(int $id): bool
    {
        return self::used('campus_id', $id);
    }

    public static function grade(int $id): bool
    {
        return self::used('grade_id', $id);
    }

    private static function used(string $column, int $id): bool
    {
        foreach (self::tablesWith($column) as $table) {
            if (DB::table($table)->where($column, $id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
