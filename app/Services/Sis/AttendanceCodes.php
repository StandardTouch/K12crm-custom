<?php

namespace App\Services\Sis;

use App\Models\Sis\AttendanceCode;
use App\Support\Tenant;
use Illuminate\Support\Collection;

/** The school's attendance codes. The five defaults are written on first use, with Arabic labels. */
class AttendanceCodes
{
    /** code, label_en, label_ar, category, counts_present, sort */
    public const DEFAULTS = [
        ['P', 'Present', 'حاضر', 'present', true, 1],
        ['A', 'Absent', 'غائب', 'absent', false, 2],
        ['L', 'Late', 'متأخر', 'late', true, 3],
        ['E', 'Excused', 'غياب بعذر', 'excused', false, 4],
        ['ED', 'Early departure', 'انصراف مبكر', 'early_departure', true, 5],
    ];

    /** @return Collection<int, AttendanceCode> */
    public static function forSchool(?int $schoolId = null): Collection
    {
        $schoolId ??= Tenant::id();

        if (! AttendanceCode::where('school_id', $schoolId)->exists()) {
            foreach (self::DEFAULTS as [$code, $en, $ar, $category, $counts, $sort]) {
                AttendanceCode::create([
                    'school_id' => $schoolId, 'code' => $code, 'label_en' => $en, 'label_ar' => $ar,
                    'category' => $category, 'counts_present' => $counts, 'sort' => $sort, 'is_demo' => false,
                ]);
            }
        }

        return AttendanceCode::orderBy('sort')->get();
    }
}
