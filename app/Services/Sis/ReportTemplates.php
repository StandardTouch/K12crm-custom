<?php

namespace App\Services\Sis;

use App\Models\Sis\ReportTemplate;
use App\Support\Tenant;

/**
 * Report templates: one default bilingual template per layout, created on first use. A school edits the sections
 * (show, hide, reorder, relabel) later; the defaults stay as they were first written.
 */
class ReportTemplates
{
    /** Layout keys and their English names. Layout-specific content is built in ReportLayouts. */
    public const LAYOUTS = [
        'british' => 'British (KS / Year, attainment and effort)',
        'american' => 'American (letter grades, credits, GPA)',
        'ib' => 'IB (1 to 7, ATL, TOK / EE / CAS)',
        'cbse' => 'CBSE (scholastic and co-scholastic)',
        'early_years' => 'Early years (developmental areas)',
        'moe' => 'Ministry of Education (percentage and totals)',
    ];

    public const SECTIONS = ['header', 'student', 'attendance', 'grades', 'skills', 'comments', 'signatures', 'footer'];

    /**
     * The template for a curriculum: the default one for that curriculum, else the school's general template,
     * creating a British general template when the school has none yet.
     */
    public static function forCurriculum(?int $curriculumId): ReportTemplate
    {
        Sis::assertEnabled();
        $template = ReportTemplate::where('curriculum_id', $curriculumId)->orderByDesc('is_default')->first()
            ?? ReportTemplate::whereNull('curriculum_id')->orderByDesc('is_default')->first();

        return $template ?? self::createDefault('british', null);
    }

    /** One general template per layout, for a new school or the demo. Existing layouts are left alone. */
    public static function ensureDefaults(): void
    {
        foreach (array_keys(self::LAYOUTS) as $layout) {
            if (! ReportTemplate::whereNull('curriculum_id')->where('layout', $layout)->exists()) {
                self::createDefault($layout, null);
            }
        }
    }

    public static function createDefault(string $layout, ?int $curriculumId = null): ReportTemplate
    {
        $label = self::LAYOUTS[$layout] ?? self::LAYOUTS['british'];

        return ReportTemplate::create([
            'school_id' => Tenant::id(),
            'name' => $label,
            'curriculum_id' => $curriculumId,
            'layout' => array_key_exists($layout, self::LAYOUTS) ? $layout : 'british',
            'sections' => array_map(fn ($key) => ['key' => $key, 'shown' => true], self::SECTIONS),
            'is_default' => true,
        ]);
    }
}
