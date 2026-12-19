<?php

namespace App\Services;

use App\Models\LookupValue;
use App\Support\Tenant;
use Illuminate\Support\Collection;

/**
 * Editable choice lists per school. A list with no rows of its own falls back to the built-in defaults,
 * so every school works before anyone edits anything.
 */
class Lookups
{
    /** Built-in defaults. Keys are stored on records; labels are shown to staff. */
    public const DEFAULTS = [
        'lost_reason' => [
            'fees' => ['Fees', 'الرسوم'],
            'location' => ['Location', 'الموقع'],
            'no_seats' => ['No seats', 'لا توجد مقاعد'],
            'chose_other' => ['Chose another school', 'اختار مدرسة أخرى'],
            'no_response' => ['No response', 'لا يوجد رد'],
            'curriculum' => ['Curriculum', 'المنهج'],
            'other' => ['Other', 'أخرى'],
        ],
    ];

    /** @return array<int, array{key: string, label: string, label_en: string, label_ar: string|null, is_active: bool}> */
    public static function options(string $list, bool $onlyActive = true): array
    {
        $rows = self::rows($list)->when($onlyActive, fn (Collection $c) => $c->where('is_active', true))->values();

        return $rows->map(fn ($r) => [
            'key' => $r->key,
            'label' => app()->getLocale() === 'ar' && $r->label_ar ? $r->label_ar : $r->label_en,
            'label_en' => $r->label_en,
            'label_ar' => $r->label_ar,
            'is_active' => (bool) $r->is_active,
        ])->all();
    }

    /** Whether a key is an active choice in this school's list. */
    public static function allows(string $list, ?string $key): bool
    {
        return $key !== null && collect(self::options($list))->contains('key', $key);
    }

    /** Stored rows, or the defaults as unsaved models when the school has none for this list. */
    private static function rows(string $list): Collection
    {
        $school = Tenant::school();
        $saved = $school ? LookupValue::where('list', $list)->orderBy('sort_order')->get() : collect();
        if ($saved->isNotEmpty()) {
            return $saved;
        }

        return collect(self::DEFAULTS[$list] ?? [])->values()->map(fn ($labels, $i) => new LookupValue([
            'list' => $list,
            'key' => array_keys(self::DEFAULTS[$list])[$i],
            'label_en' => $labels[0],
            'label_ar' => $labels[1],
            'sort_order' => $i,
            'is_active' => true,
        ]));
    }
}
