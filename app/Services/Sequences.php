<?php

namespace App\Services;

use App\Models\Sequence;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Reference numbers like INQ-26-000123. Row is locked on write so two officers
 * never get the same number.
 */
class Sequences
{
    public static function next(string $type, ?string $prefix = null): string
    {
        $schoolId = Tenant::id();

        return DB::transaction(function () use ($type, $schoolId, $prefix) {
            DB::table('sequences')->insertOrIgnore([
                'school_id' => $schoolId, 'type' => $type, 'last_value' => 0,
            ]);

            $row = DB::table('sequences')
                ->where('school_id', $schoolId)->where('type', $type)
                ->lockForUpdate()->first();

            $value = $row->last_value + 1;
            DB::table('sequences')->where('id', $row->id)->update(['last_value' => $value]);

            return sprintf('%s-%s-%06d', $prefix ?? strtoupper($type), now()->format('y'), $value);
        });
    }
}
