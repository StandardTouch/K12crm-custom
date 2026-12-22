<?php

namespace App\Services;

use App\Models\Curriculum;
use App\Models\Grade;
use App\Support\Tenant;
use Carbon\Carbon;

/**
 * Curriculum rules: each one has its own age cut-off date. A school sets the date per curriculum;
 * a grade belongs to one curriculum. Without a curriculum, the old default (1 September) applies.
 */
class Curricula
{
    /** Presets a school can start from. Dates are defaults; each school can change them. */
    public const PRESETS = [
        'british' => ['British', 'البريطاني', 9, 1],
        'american' => ['American', 'الأمريكي', 9, 1],
        'ib' => ['International Baccalaureate', 'البكالوريا الدولية', 9, 1],
        'cbse' => ['CBSE', 'سي بي إس إي', 4, 1],
        'saudi' => ['Saudi national', 'السعودي', 9, 1],
        'uae_moe' => ['UAE Ministry', 'وزارة التربية الإماراتية', 9, 1],
        'other' => ['Other', 'أخرى', 9, 1],
    ];

    public const DEFAULT_MONTH = 9;
    public const DEFAULT_DAY = 1;

    /** The cut-off date for an academic year, for the grade's curriculum (or the default). */
    public static function cutoffFor(?Grade $grade, int $academicYear): Carbon
    {
        $curriculum = $grade?->curriculum_id ? Curriculum::find($grade->curriculum_id) : null;
        $month = $curriculum?->cutoff_month ?? self::DEFAULT_MONTH;
        $day = $curriculum?->cutoff_day ?? self::DEFAULT_DAY;

        return Carbon::create($academicYear, $month, $day)->startOfDay();
    }

    /** Age in whole years on the cut-off date, or null when there is no date of birth. */
    public static function ageAtCutoff(?Carbon $dob, ?Grade $grade, int $academicYear): ?int
    {
        return $dob ? (int) $dob->diffInYears(self::cutoffFor($grade, $academicYear)) : null;
    }

    /** Whether a child of this age on the cut-off date fits the grade's age range. */
    public static function fitsGrade(?Carbon $dob, Grade $grade, int $academicYear): bool
    {
        $age = self::ageAtCutoff($dob, $grade, $academicYear);

        return $age !== null && $age >= $grade->min_age && $age <= $grade->max_age;
    }

    /** The date-of-birth window of each grade for an academic year, highest grade first. Matches fitsGrade(). */
    public static function gradeDobRanges(int $academicYear): array
    {
        return Grade::orderByDesc('sort_order')->get()->map(function (Grade $grade) use ($academicYear) {
            $cutoff = self::cutoffFor($grade, $academicYear);

            return [
                'id' => $grade->id,
                'name' => $grade->name,
                'dob_from' => $cutoff->copy()->subYears($grade->max_age + 1)->addDay()->toDateString(),
                'dob_to' => $cutoff->copy()->subYears($grade->min_age)->toDateString(),
            ];
        })->values()->all();
    }

    /** Creates the presets for a school that has none yet. */
    public static function seedPresets(): void
    {
        $school = Tenant::school();
        foreach (self::PRESETS as $key => [$en, $ar, $month, $day]) {
            Curriculum::firstOrCreate(
                ['school_id' => $school->id, 'key' => $key],
                ['name_en' => $en, 'name_ar' => $ar, 'cutoff_month' => $month, 'cutoff_day' => $day, 'is_active' => true],
            );
        }
    }
}
