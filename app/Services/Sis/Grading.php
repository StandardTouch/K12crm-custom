<?php

namespace App\Services\Sis;

use App\Models\Sis\GradingScheme;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Grading schemes: presets, the scheme that applies to a campus, curriculum and year, band lookup and rounding.
 *
 * Bands are lower bounds: a value gets the band with the highest min that the value reaches. max is shown
 * to people but does not decide the band, so a value between two bands never falls through a gap.
 * Versioning: a scheme with locked_at set is in use, so a save creates the next version row (parent_id keeps
 * the family) and the old row is made inactive. Otherwise the save changes the row in place.
 */
class Grading
{
    /** Preset schemes. Labels are English and Arabic; points feed GPA-style averages later. */
    public const PRESETS = [
        'percentage' => [
            'name' => 'Percentage', 'type' => 'percent', 'rounding_decimals' => 0, 'rounding_mode' => 'half_up', 'pass_mark' => 50,
            'bands' => [
                ['min' => 90, 'max' => 100, 'label' => 'Excellent', 'label_ar' => 'ممتاز', 'points' => null],
                ['min' => 75, 'max' => 89, 'label' => 'Very good', 'label_ar' => 'جيد جدا', 'points' => null],
                ['min' => 60, 'max' => 74, 'label' => 'Good', 'label_ar' => 'جيد', 'points' => null],
                ['min' => 50, 'max' => 59, 'label' => 'Pass', 'label_ar' => 'ناجح', 'points' => null],
                ['min' => 0, 'max' => 49, 'label' => 'Below pass', 'label_ar' => 'دون المستوى', 'points' => null],
            ],
        ],
        'us_letter' => [
            'name' => 'US letter A-F', 'type' => 'letter', 'rounding_decimals' => 0, 'rounding_mode' => 'half_up', 'pass_mark' => 60,
            'bands' => [
                ['min' => 90, 'max' => 100, 'label' => 'A', 'label_ar' => 'A', 'points' => 4.0],
                ['min' => 80, 'max' => 89, 'label' => 'B', 'label_ar' => 'B', 'points' => 3.0],
                ['min' => 70, 'max' => 79, 'label' => 'C', 'label_ar' => 'C', 'points' => 2.0],
                ['min' => 60, 'max' => 69, 'label' => 'D', 'label_ar' => 'D', 'points' => 1.0],
                ['min' => 0, 'max' => 59, 'label' => 'F', 'label_ar' => 'F', 'points' => 0.0],
            ],
        ],
        'uk_gcse' => [
            'name' => 'UK GCSE 9-1', 'type' => 'points', 'rounding_decimals' => 0, 'rounding_mode' => 'half_up', 'pass_mark' => 40,
            'bands' => [
                ['min' => 90, 'max' => 100, 'label' => '9', 'label_ar' => '9', 'points' => 9],
                ['min' => 80, 'max' => 89, 'label' => '8', 'label_ar' => '8', 'points' => 8],
                ['min' => 70, 'max' => 79, 'label' => '7', 'label_ar' => '7', 'points' => 7],
                ['min' => 60, 'max' => 69, 'label' => '6', 'label_ar' => '6', 'points' => 6],
                ['min' => 50, 'max' => 59, 'label' => '5', 'label_ar' => '5', 'points' => 5],
                ['min' => 40, 'max' => 49, 'label' => '4', 'label_ar' => '4', 'points' => 4],
                ['min' => 30, 'max' => 39, 'label' => '3', 'label_ar' => '3', 'points' => 3],
                ['min' => 20, 'max' => 29, 'label' => '2', 'label_ar' => '2', 'points' => 2],
                ['min' => 10, 'max' => 19, 'label' => '1', 'label_ar' => '1', 'points' => 1],
                ['min' => 0, 'max' => 9, 'label' => 'U', 'label_ar' => 'U', 'points' => 0],
            ],
        ],
        'ib' => [
            'name' => 'IB 1-7', 'type' => 'points', 'rounding_decimals' => 0, 'rounding_mode' => 'half_up', 'pass_mark' => 40,
            'bands' => [
                ['min' => 93, 'max' => 100, 'label' => '7', 'label_ar' => '7', 'points' => 7],
                ['min' => 80, 'max' => 92, 'label' => '6', 'label_ar' => '6', 'points' => 6],
                ['min' => 70, 'max' => 79, 'label' => '5', 'label_ar' => '5', 'points' => 5],
                ['min' => 60, 'max' => 69, 'label' => '4', 'label_ar' => '4', 'points' => 4],
                ['min' => 50, 'max' => 59, 'label' => '3', 'label_ar' => '3', 'points' => 3],
                ['min' => 40, 'max' => 49, 'label' => '2', 'label_ar' => '2', 'points' => 2],
                ['min' => 0, 'max' => 39, 'label' => '1', 'label_ar' => '1', 'points' => 1],
            ],
        ],
        'cbse' => [
            'name' => 'CBSE A1-E2', 'type' => 'letter', 'rounding_decimals' => 0, 'rounding_mode' => 'half_up', 'pass_mark' => 33,
            'bands' => [
                ['min' => 91, 'max' => 100, 'label' => 'A1', 'label_ar' => 'A1', 'points' => 10],
                ['min' => 81, 'max' => 90, 'label' => 'A2', 'label_ar' => 'A2', 'points' => 9],
                ['min' => 71, 'max' => 80, 'label' => 'B1', 'label_ar' => 'B1', 'points' => 8],
                ['min' => 61, 'max' => 70, 'label' => 'B2', 'label_ar' => 'B2', 'points' => 7],
                ['min' => 51, 'max' => 60, 'label' => 'C1', 'label_ar' => 'C1', 'points' => 6],
                ['min' => 41, 'max' => 50, 'label' => 'C2', 'label_ar' => 'C2', 'points' => 5],
                ['min' => 33, 'max' => 40, 'label' => 'D', 'label_ar' => 'D', 'points' => 4],
                ['min' => 21, 'max' => 32, 'label' => 'E1', 'label_ar' => 'E1', 'points' => 0],
                ['min' => 0, 'max' => 20, 'label' => 'E2', 'label_ar' => 'E2', 'points' => 0],
            ],
        ],
        'standards_1_4' => [
            'name' => 'Standards 1-4', 'type' => 'standards', 'rounding_decimals' => 0, 'rounding_mode' => 'half_up', 'pass_mark' => 50,
            'bands' => [
                ['min' => 75, 'max' => 100, 'label' => 'Exceeding', 'label_ar' => 'متجاوز', 'points' => 4],
                ['min' => 50, 'max' => 74, 'label' => 'Secure', 'label_ar' => 'متقن', 'points' => 3],
                ['min' => 25, 'max' => 49, 'label' => 'Developing', 'label_ar' => 'قيد التطور', 'points' => 2],
                ['min' => 0, 'max' => 24, 'label' => 'Beginning', 'label_ar' => 'مبتدئ', 'points' => 1],
            ],
        ],
        'early_years' => [
            'name' => 'Early years rubric', 'type' => 'rubric', 'rounding_decimals' => 0, 'rounding_mode' => 'half_up', 'pass_mark' => null,
            'bands' => [
                ['min' => 80, 'max' => 100, 'label' => 'Exceeding', 'label_ar' => 'متجاوز', 'points' => 3],
                ['min' => 50, 'max' => 79, 'label' => 'Expected', 'label_ar' => 'متوقع', 'points' => 2],
                ['min' => 0, 'max' => 49, 'label' => 'Emerging', 'label_ar' => 'ناشئ', 'points' => 1],
            ],
        ],
    ];

    /**
     * The scheme that applies to a campus, curriculum and year. The most specific active scheme wins:
     * a campus match counts 4, a curriculum match 2 and a year match 1. A scheme with no value for a field
     * applies to any value there. Ties go to the newest scheme. Null when none applies.
     */
    public static function schemeFor(?int $campusId, ?int $curriculumId, ?int $yearId): ?GradingScheme
    {
        Sis::assertEnabled();
        $best = null;
        $bestScore = -1;

        $candidates = GradingScheme::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('campus_id')->when($campusId, fn ($w) => $w->orWhere('campus_id', $campusId)))
            ->where(fn ($q) => $q->whereNull('curriculum_id')->when($curriculumId, fn ($w) => $w->orWhere('curriculum_id', $curriculumId)))
            ->where(fn ($q) => $q->whereNull('academic_year_id')->when($yearId, fn ($w) => $w->orWhere('academic_year_id', $yearId)))
            ->get();

        foreach ($candidates as $scheme) {
            $score = ($scheme->campus_id && $scheme->campus_id === $campusId ? 4 : 0)
                + ($scheme->curriculum_id && $scheme->curriculum_id === $curriculumId ? 2 : 0)
                + ($scheme->academic_year_id && $scheme->academic_year_id === $yearId ? 1 : 0);
            if ($score > $bestScore || ($score === $bestScore && $scheme->id > $best->id)) {
                $best = $scheme;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /** Rounds a value with the scheme's decimals and mode. */
    public static function round(GradingScheme $scheme, float $value): float
    {
        $mode = $scheme->rounding_mode === 'half_down' ? PHP_ROUND_HALF_DOWN : PHP_ROUND_HALF_UP;

        return round($value, (int) $scheme->rounding_decimals, $mode);
    }

    /**
     * The band for a percentage: the value is rounded first, then the band with the highest min it reaches.
     * Returns label, label_ar, points, min and max, or an empty array when the value is below every band.
     *
     * @return array{label?: string, label_ar?: ?string, points?: float|int|null, min?: float, max?: float}
     */
    public static function band(GradingScheme $scheme, float $percent): array
    {
        $value = self::round($scheme, $percent);
        $bands = collect($scheme->bands ?? [])->sortByDesc(fn ($b) => (float) $b['min']);

        $band = $bands->first(fn ($b) => $value >= (float) $b['min']);
        if (! $band) {
            return [];
        }

        return [
            'label' => $band['label'],
            'label_ar' => $band['label_ar'] ?? null,
            'points' => $band['points'] ?? null,
            'min' => (float) $band['min'],
            'max' => (float) ($band['max'] ?? 100),
        ];
    }

    /** Creates a scheme from a preset for a scope (campus, curriculum, year may be null). */
    public static function createFromPreset(string $preset, array $scope = []): GradingScheme
    {
        Sis::assertEnabled();
        $def = self::PRESETS[$preset] ?? throw ValidationException::withMessages(['preset' => __('sis_grading.error_unknown_preset')]);

        $scheme = GradingScheme::create([
            'school_id' => Tenant::id(),
            'campus_id' => $scope['campus_id'] ?? null,
            'curriculum_id' => $scope['curriculum_id'] ?? null,
            'academic_year_id' => $scope['academic_year_id'] ?? null,
            'name' => $scope['name'] ?? $def['name'],
            'preset' => $preset,
            'type' => $def['type'],
            'bands' => $def['bands'],
            'rounding_decimals' => $def['rounding_decimals'],
            'rounding_mode' => $def['rounding_mode'],
            'pass_mark' => $def['pass_mark'],
            'version' => 1,
            'is_active' => true,
        ]);
        SisAudit::record('setup.grading.create', $scheme, null, $scheme->toArray());

        return $scheme;
    }

    /**
     * Saves a scheme. When it is locked, the save creates version N+1 and deactivates the old row.
     *
     * @param  array{name?: string, campus_id?: ?int, curriculum_id?: ?int, academic_year_id?: ?int, rounding_decimals?: int, rounding_mode?: string, pass_mark?: ?float, bands?: list<array>}  $data
     */
    public static function save(GradingScheme $scheme, array $data): GradingScheme
    {
        Sis::assertEnabled();
        $bands = array_key_exists('bands', $data) ? self::checkBands($data['bands']) : $scheme->bands;

        return DB::transaction(function () use ($scheme, $data, $bands) {
            $before = $scheme->toArray();
            $fields = [
                'name' => $data['name'] ?? $scheme->name,
                'campus_id' => array_key_exists('campus_id', $data) ? $data['campus_id'] : $scheme->campus_id,
                'curriculum_id' => array_key_exists('curriculum_id', $data) ? $data['curriculum_id'] : $scheme->curriculum_id,
                'academic_year_id' => array_key_exists('academic_year_id', $data) ? $data['academic_year_id'] : $scheme->academic_year_id,
                'rounding_decimals' => $data['rounding_decimals'] ?? $scheme->rounding_decimals,
                'rounding_mode' => $data['rounding_mode'] ?? $scheme->rounding_mode,
                'pass_mark' => array_key_exists('pass_mark', $data) ? $data['pass_mark'] : $scheme->pass_mark,
                'bands' => $bands,
            ];

            if (! $scheme->isLocked()) {
                $scheme->fill($fields)->save();
                SisAudit::record('setup.grading.update', $scheme, $before, $scheme->fresh()->toArray());

                return $scheme->fresh();
            }

            $scheme->forceFill(['is_active' => false])->save();
            $next = GradingScheme::create(array_merge($fields, [
                'school_id' => $scheme->school_id,
                'parent_id' => $scheme->parent_id ?? $scheme->id,
                'preset' => $scheme->preset,
                'type' => $scheme->type,
                'version' => $scheme->version + 1,
                'is_active' => true,
                'is_demo' => $scheme->is_demo,
            ]));
            SisAudit::record('setup.grading.new_version', $next, $before, $next->toArray());

            return $next;
        });
    }

    /**
     * Bands need a numeric min between 0 and 100, a max not below the min, a label, and no two bands with the same min.
     *
     * @return list<array{min: float, max: float, label: string, label_ar: ?string, points: ?float}>
     */
    private static function checkBands(array $bands): array
    {
        if ($bands === []) {
            throw ValidationException::withMessages(['bands' => __('sis_grading.error_bands_needed')]);
        }
        $mins = [];
        $out = [];
        foreach (array_values($bands) as $i => $b) {
            $min = (float) ($b['min'] ?? -1);
            $max = (float) ($b['max'] ?? -1);
            if ($min < 0 || $max > 100 || $max < $min) {
                throw ValidationException::withMessages(["bands.$i.max" => __('sis_grading.error_band_range')]);
            }
            if (in_array($min, $mins, true)) {
                throw ValidationException::withMessages(["bands.$i.min" => __('sis_grading.error_band_duplicate')]);
            }
            $mins[] = $min;
            $out[] = [
                'min' => $min, 'max' => $max,
                'label' => trim((string) ($b['label'] ?? '')),
                'label_ar' => isset($b['label_ar']) && trim((string) $b['label_ar']) !== '' ? trim((string) $b['label_ar']) : null,
                'points' => isset($b['points']) && $b['points'] !== '' ? (float) $b['points'] : null,
            ];
            if ($out[$i]['label'] === '') {
                throw ValidationException::withMessages(["bands.$i.label" => __('sis_grading.error_band_label')]);
            }
        }

        return $out;
    }
}
