<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Inquiry;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\User;
use App\Models\School;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;

/**
 * Report builder over a fixed set of datasets. Only whitelisted columns and filters are allowed,
 * so a definition can never read a column or table it should not (this also makes AI-written
 * definitions safe to run). Every query is scoped to the current school by the model's scope.
 */
class ReportBuilder
{
    /** dataset => [model, allowed columns, allowed filter columns] */
    public const DATASETS = [
        'inquiries' => [Inquiry::class, ['ref_no', 'parent_name', 'child_name', 'source', 'status', 'score', 'created_at'], ['source', 'status']],
        'applications' => [Application::class, ['ref_no', 'stage', 'academic_year', 'created_at'], ['stage', 'academic_year']],
        'payments' => [Payment::class, ['amount_minor', 'method', 'status', 'created_at'], ['method', 'status']],
        'tickets' => [Ticket::class, ['ref_no', 'subject', 'category', 'priority', 'status', 'sla_breached', 'created_at'], ['category', 'priority', 'status']],
    ];

    /** The permission each dataset needs, on top of reports.view. */
    public const DATASET_PERMISSIONS = [
        'inquiries' => 'reports.admissions.view', 'applications' => 'reports.admissions.view',
        'tickets' => 'reports.admissions.view', 'payments' => 'reports.finance.view',
    ];

    public static function permissionFor(string $dataset): ?string
    {
        return self::DATASET_PERMISSIONS[$dataset] ?? null;
    }

    /** The datasets this user may read. */
    public static function allowedDatasets(?User $user): array
    {
        return array_filter(self::DATASETS, fn ($d, $k) => (bool) $user?->can(self::DATASET_PERMISSIONS[$k] ?? '__none__'), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param array{dataset: string, columns: string[], filters?: array<string, string>} $definition
     * @return array{headers: string[], rows: array<int, array<int, mixed>>}
     */
    public static function run(array $definition): array
    {
        $dataset = $definition['dataset'] ?? '';
        abort_unless(isset(self::DATASETS[$dataset]), 422, __('ui.report.unknown_dataset'));
        [$model, $allowedColumns, $allowedFilters] = self::DATASETS[$dataset];

        $columns = array_values(array_unique($definition['columns'] ?? []));
        abort_if(!$columns, 422, __('ui.report.choose_at_least_one_column'));
        foreach ($columns as $c) {
            abort_unless(in_array($c, $allowedColumns, true), 422, __('ui.report.column_not_allowed', ['name' => $c]));
        }

        $query = $model::query()->select($columns)->limit(5000);
        foreach ($definition['filters'] ?? [] as $col => $value) {
            abort_unless(in_array($col, $allowedFilters, true), 422, __('ui.report.filter_not_allowed', ['name' => $col]));
            if ($value !== '' && $value !== null) {
                $query->where($col, $value);
            }
        }

        return [
            'headers' => $columns,
            'rows' => $query->get()->map(fn ($r) => array_map(fn ($c) => self::cell($r->{$c}), $columns))->values()->all(),
        ];
    }

    /**
     * The same report across every school in the group, one row per record with a school column.
     * Each school runs in its own tenant scope, so no school's data leaks into another's rows.
     * The caller must hold group.view.
     */
    public static function runForGroup(array $definition): array
    {
        $original = Tenant::school();
        if (!$original) {
            return ['headers' => array_merge(['School'], $definition['columns'] ?? []), 'rows' => []];
        }
        $headers = null;
        $rows = [];

        try {
            // Only schools in the current school's education group.
            foreach (School::withoutGlobalScopes()->where('education_group_id', $original->education_group_id)->orderBy('name')->get() as $school) {
                Tenant::set($school);
                $result = self::run($definition);
                $headers ??= $result['headers'];
                foreach ($result['rows'] as $row) {
                    $rows[] = array_merge([$school->name], $row);
                }
            }
        } finally {
            Tenant::set($original);
        }

        return [
            'headers' => array_merge(['School'], $headers ?? ($definition['columns'] ?? [])),
            'rows' => $rows,
        ];
    }

    /** Flattens dates and booleans so CSV and screens show the same text. */
    private static function cell(mixed $v): mixed
    {
        return match (true) {
            $v instanceof \DateTimeInterface => $v->format('Y-m-d H:i'),
            is_bool($v) => $v ? 'Yes' : 'No',
            default => $v,
        };
    }
}
