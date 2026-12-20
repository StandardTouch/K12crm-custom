<?php

namespace App\Services\Sis;

/**
 * Curriculum report layouts. Each layout turns the same snapshot (results, attendance, homeroom comment, history)
 * into columns, rows and summary lines, so one PDF view draws them all. Labels are English and Arabic.
 *
 *  british     KS / year: mark, attainment band, GCSE-style predicted points, effort, attendance
 *  american    letter grades, credits, grade points, term and cumulative GPA, honor roll
 *  ib          scores 1 to 7, ATL, TOK / EE / CAS from the homeroom extra fields
 *  cbse        scholastic subjects, co-scholastic areas (from extra), scholastic average
 *  early_years developmental areas (Emerging / Expected / Exceeding) from extra, else the rubric bands
 *  moe         percentage per subject, subject totals, overall average (Saudi / UAE MoE style)
 */
class ReportLayouts
{
    /**
     * @param  list<array<string, mixed>>  $results  rows from ReportCards::snapshot
     * @param  list<array<string, mixed>>  $history  result rows from the student's other published periods
     * @param  array<string, mixed>  $extra  homeroom extra fields (atl, tok, ee, cas, coscholastic, areas)
     * @return array{key: string, title: string, titleAr: string, columns: list<array{key: string, label: string, labelAr: string}>, rows: list<array<string, mixed>>, summary: list<array{label: string, labelAr: string, value: mixed}>}
     */
    public static function build(string $layout, array $results, array $history, array $extra, ?array $attendance, ?string $effort): array
    {
        $method = match ($layout) {
            'american' => 'american',
            'ib' => 'ib',
            'cbse' => 'cbse',
            'early_years' => 'earlyYears',
            'moe' => 'moe',
            default => 'british',
        };

        $out = self::$method($results, $history, $extra, $attendance, $effort);
        $key = array_key_exists($layout, ReportTemplates::LAYOUTS) ? $layout : 'british';

        return $out + [
            'key' => $key,
            'title' => ReportTemplates::LAYOUTS[$key],
            'titleAr' => self::TITLES_AR[$key],
        ];
    }

    private const TITLES_AR = [
        'british' => 'المرحلة الأساسية والصف',
        'american' => 'الحروف والساعات والمعدل التراكمي',
        'ib' => 'من 1 إلى 7 ومهارات التعلم وTOK وEE وCAS',
        'cbse' => 'المواد الدراسية والأنشطة المصاحبة',
        'early_years' => 'المجالات التنموية',
        'moe' => 'النسب المئوية ومجاميع المواد',
    ];

    private static function british(array $results, array $history, array $extra, ?array $attendance, ?string $effort): array
    {
        $rows = array_map(fn ($r) => [
            'subject' => $r['subject'], 'subjectAr' => $r['subjectAr'] ?? null,
            'mark' => $r['percent'], 'attainment' => $r['band'], 'predicted' => $r['points'],
        ], $results);

        return [
            'columns' => [
                self::col('subject', 'Subject', 'المادة'),
                self::col('mark', 'Mark', 'الدرجة'),
                self::col('attainment', 'Attainment', 'مستوى التحصيل'),
                self::col('predicted', 'Predicted points', 'النقاط المتوقعة'),
            ],
            'rows' => $rows,
            'summary' => [
                self::line('Effort', 'الجهد', $effort ? ucfirst(str_replace('_', ' ', $effort)) : null),
                self::line('Attendance', 'الحضور', self::attendanceText($attendance)),
            ],
        ];
    }

    private static function american(array $results, array $history, array $extra, ?array $attendance, ?string $effort): array
    {
        $rows = array_map(fn ($r) => [
            'subject' => $r['subject'], 'subjectAr' => $r['subjectAr'] ?? null,
            'grade' => $r['band'], 'credits' => $r['credits'] ?? null, 'points' => $r['points'],
        ], $results);
        $term = Gpa::weighted(array_map(fn ($r) => ['points' => $r['points'], 'credits' => $r['credits'] ?? null], $results));
        $cumulative = Gpa::weighted(array_map(fn ($r) => ['points' => $r['points'], 'credits' => $r['credits'] ?? null], array_merge($history, $results)));

        return [
            'columns' => [
                self::col('subject', 'Course', 'المقرر'),
                self::col('grade', 'Letter grade', 'التقدير'),
                self::col('credits', 'Credits', 'الساعات'),
                self::col('points', 'Grade points', 'نقاط الدرجة'),
            ],
            'rows' => $rows,
            'summary' => [
                self::line('Term GPA', 'معدل الفصل', $term !== null ? number_format($term, 2) : null),
                self::line('Cumulative GPA', 'المعدل التراكمي', $cumulative !== null ? number_format($cumulative, 2) : null),
                self::line('Honor roll', 'لوحة الشرف', Gpa::honorRoll($term) ? 'Yes' : 'No', 'نعم'),
            ],
        ];
    }

    private static function ib(array $results, array $history, array $extra, ?array $attendance, ?string $effort): array
    {
        $rows = array_map(fn ($r) => [
            'subject' => $r['subject'], 'subjectAr' => $r['subjectAr'] ?? null,
            'score' => $r['points'] ?? $r['band'],
        ], $results);

        return [
            'columns' => [
                self::col('subject', 'Subject group', 'المجموعة'),
                self::col('score', 'Score (1 to 7)', 'الدرجة من 7'),
            ],
            'rows' => $rows,
            'summary' => [
                self::line('Approaches to learning', 'مهارات التعلم', ($extra['atl'] ?? '') ?: null),
                self::line('Theory of knowledge', 'نظرية المعرفة', ($extra['tok'] ?? '') ?: null),
                self::line('Extended essay', 'البحث الموسع', ($extra['ee'] ?? '') ?: null),
                self::line('Creativity, activity, service', 'الإبداع والنشاط والخدمة', ($extra['cas'] ?? '') ?: null),
            ],
        ];
    }

    private static function cbse(array $results, array $history, array $extra, ?array $attendance, ?string $effort): array
    {
        $rows = array_map(fn ($r) => [
            'subject' => $r['subject'], 'subjectAr' => $r['subjectAr'] ?? null,
            'mark' => $r['percent'], 'grade' => $r['band'],
        ], $results);
        foreach (self::lines($extra['coscholastic'] ?? null) as [$area, $level]) {
            $rows[] = ['subject' => $area, 'subjectAr' => null, 'mark' => null, 'grade' => $level];
        }
        $marks = array_filter(array_column($results, 'percent'), fn ($v) => $v !== null);
        $average = $marks ? round(array_sum($marks) / count($marks), 1) : null;

        return [
            'columns' => [
                self::col('subject', 'Scholastic and co-scholastic area', 'المجال'),
                self::col('mark', 'Mark', 'الدرجة'),
                self::col('grade', 'Grade', 'التقدير'),
            ],
            'rows' => $rows,
            'summary' => [
                self::line('Scholastic average', 'متوسط الدرجات', $average),
                self::line('Attendance', 'الحضور', self::attendanceText($attendance)),
            ],
        ];
    }

    private static function earlyYears(array $results, array $history, array $extra, ?array $attendance, ?string $effort): array
    {
        $areas = self::lines($extra['areas'] ?? null);
        $rows = $areas !== []
            ? array_map(fn ($a) => ['subject' => $a[0], 'level' => $a[1]], $areas)
            : array_map(fn ($r) => ['subject' => $r['subject'], 'level' => $r['band']], $results);

        return [
            'columns' => [
                self::col('subject', 'Developmental area', 'المجال التنموي'),
                self::col('level', 'Level (Emerging, Expected, Exceeding)', 'المستوى (ناشئ، متوقع، متجاوز)'),
            ],
            'rows' => $rows,
            'summary' => [
                self::line('Attendance', 'الحضور', self::attendanceText($attendance)),
            ],
        ];
    }

    private static function moe(array $results, array $history, array $extra, ?array $attendance, ?string $effort): array
    {
        $rows = array_map(fn ($r) => [
            'subject' => $r['subject'], 'subjectAr' => $r['subjectAr'] ?? null,
            'mark' => $r['percent'], 'total' => $r['percent'], 'grade' => $r['band'],
        ], $results);
        $marks = array_filter(array_column($results, 'percent'), fn ($v) => $v !== null);
        $total = $marks ? round(array_sum($marks) / count($marks), 1) : null;

        return [
            'columns' => [
                self::col('subject', 'Subject', 'المادة'),
                self::col('mark', 'Mark out of 100', 'الدرجة من 100'),
                self::col('total', 'Subject total', 'مجموع المادة'),
                self::col('grade', 'Grade', 'التقدير'),
            ],
            'rows' => $rows,
            'summary' => [
                self::line('Overall average', 'المعدل العام', $total),
                self::line('Attendance', 'الحضور', self::attendanceText($attendance)),
            ],
        ];
    }

    private static function col(string $key, string $label, string $labelAr): array
    {
        return ['key' => $key, 'label' => $label, 'labelAr' => $labelAr];
    }

    private static function line(string $label, string $labelAr, mixed $value, ?string $valueAr = null): array
    {
        return ['label' => $label, 'labelAr' => $labelAr, 'value' => $value, 'valueAr' => $valueAr];
    }

    private static function attendanceText(?array $attendance): ?string
    {
        if (! $attendance || ! ($attendance['total'] ?? 0)) {
            return null;
        }

        return $attendance['present'].' / '.$attendance['total'].($attendance['percent'] !== null ? ' ('.$attendance['percent'].'%)' : '');
    }

    /**
     * "Name: value" lines from a text field, one per line. Blank lines and lines with no colon are skipped.
     *
     * @return list<array{0: string, 1: string}>
     */
    private static function lines(?string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', (string) $text) ?: [] as $line) {
            if (! str_contains($line, ':')) {
                continue;
            }
            [$a, $b] = array_map('trim', explode(':', $line, 2));
            if ($a !== '' && $b !== '') {
                $out[] = [$a, $b];
            }
        }

        return $out;
    }
}
