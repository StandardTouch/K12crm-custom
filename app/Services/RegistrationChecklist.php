<?php

namespace App\Services;

use App\Models\Application;
use App\Support\Tenant;
use Illuminate\Support\Str;

/** The school's own registration checklist (bilingual), used on the application and checked at enrolment. */
class RegistrationChecklist
{
    public const DEFAULTS = [
        ['key' => 'birth_certificate', 'label_en' => 'Birth certificate', 'label_ar' => 'شهادة الميلاد', 'required' => true, 'document_type_id' => null],
        ['key' => 'passport', 'label_en' => 'Passport copy', 'label_ar' => 'نسخة جواز السفر', 'required' => true, 'document_type_id' => null],
        ['key' => 'national_id', 'label_en' => 'National ID or residence card', 'label_ar' => 'الهوية الوطنية أو بطاقة الإقامة', 'required' => true, 'document_type_id' => null],
        ['key' => 'previous_report', 'label_en' => 'Previous school report', 'label_ar' => 'تقرير المدرسة السابقة', 'required' => true, 'document_type_id' => null],
        ['key' => 'vaccination', 'label_en' => 'Vaccination record', 'label_ar' => 'سجل التطعيمات', 'required' => true, 'document_type_id' => null],
    ];

    /** Labels of the old hard-coded list. Ticks saved under them still count. */
    public const LEGACY_LABELS = [
        'birth_certificate' => 'Birth certificate', 'passport' => 'Passport copy', 'national_id' => 'Emirates ID or Iqama',
        'previous_report' => 'Previous school report', 'vaccination' => 'Vaccination record',
    ];

    public static function items(): array
    {
        $own = Tenant::school()->setting('registration_checklist');

        return is_array($own) && $own !== [] ? array_values($own) : self::DEFAULTS;
    }

    public static function forApplication(Application $a): array
    {
        $saved = $a->checklist ?? [];
        $ar = app()->getLocale() === 'ar';
        $verified = null;

        return array_map(function (array $item) use ($a, $saved, $ar, &$verified) {
            $key = $item['key'];
            $done = array_key_exists($key, $saved)
                ? (bool) $saved[$key]
                : (bool) ($saved[self::LEGACY_LABELS[$key] ?? $item['label_en']] ?? false);
            if (! $done && ! empty($item['document_type_id'])) {
                $verified ??= $a->documents()->where('status', 'Verified')->pluck('document_type_id')->all();
                $done = in_array((int) $item['document_type_id'], array_map('intval', $verified), true);
            }

            return $item + [
                'label' => $ar && filled($item['label_ar'] ?? null) ? $item['label_ar'] : $item['label_en'],
                'done' => $done,
            ];
        }, self::items());
    }

    /** @return list<string> labels of required items that are not done */
    public static function openRequired(Application $a): array
    {
        return collect(self::forApplication($a))
            ->filter(fn ($i) => ! empty($i['required']) && ! $i['done'])->pluck('label')->values()->all();
    }

    public static function save(array $items): void
    {
        $used = [];
        $clean = [];
        foreach ($items as $item) {
            $base = filled($item['key'] ?? null) ? $item['key'] : (Str::slug($item['label_en'], '_') ?: 'item');
            $key = $base;
            for ($n = 2; isset($used[$key]); $n++) {
                $key = $base.'_'.$n;
            }
            $used[$key] = true;
            $clean[] = [
                'key' => $key, 'label_en' => $item['label_en'], 'label_ar' => $item['label_ar'] ?? null,
                'required' => (bool) ($item['required'] ?? false),
                'document_type_id' => empty($item['document_type_id']) ? null : (int) $item['document_type_id'],
            ];
        }
        $school = Tenant::school();
        $school->update(['settings' => array_merge($school->settings ?? [], ['registration_checklist' => $clean])]);
    }
}
