<?php

namespace App\Services;

/**
 * Turns a plain question ("how many enrolled this year", "open tickets past SLA") into a
 * ReportBuilder definition. Keyword rules only for now, so it works with no AI key set.
 * The definition still goes through ReportBuilder's whitelist, so nothing new can be read.
 */
class AiReport
{
    /** @return array{dataset: string, columns: string[], filters: array<string, string>, explanation: string}|null */
    public static function fromQuestion(string $question): ?array
    {
        $q = mb_strtolower(trim($question));
        if ($q === '') {
            return null;
        }

        if (preg_match('/ticket|support|sla|complain|issue/', $q)) {
            $filters = [];
            if (str_contains($q, 'open')) {
                $filters['status'] = 'Open';
            }

            return self::build('tickets', ['ref_no', 'subject', 'priority', 'status', 'sla_breached', 'created_at'], $filters,
                'Support tickets'.($filters ? ' that are open' : '').'.');
        }

        if (preg_match('/payment|paid|revenue|collect|money|fees? received/', $q)) {
            return self::build('payments', ['amount_minor', 'method', 'status', 'created_at'], [],
                'Payments received. Amounts are in minor units (fils/halalas).');
        }

        if (preg_match('/enrol|enroll|registration|admitted|applications?|stage/', $q)) {
            $filters = [];
            if (preg_match('/enrol|enroll/', $q)) {
                $filters['stage'] = 'Enrolled';
            }
            if (preg_match('/(\d{4})/', $q, $m)) {
                $filters['academic_year'] = $m[1];
            }

            return self::build('applications', ['ref_no', 'stage', 'academic_year', 'created_at'], $filters,
                'Applications'.(isset($filters['stage']) ? ' that are enrolled' : '').'.');
        }

        if (preg_match('/lead|inquir|enquir|prospect|parent|source/', $q)) {
            $filters = [];
            foreach (['website', 'whatsapp', 'meta', 'google'] as $source) {
                if (str_contains($q, $source)) {
                    $filters['source'] = $source === 'meta' ? 'meta-lead-ads' : $source;
                    break;
                }
            }

            return self::build('inquiries', ['ref_no', 'parent_name', 'child_name', 'source', 'status', 'score', 'created_at'], $filters,
                'Leads and inquiries'.($filters ? ' from '.$filters['source'] : '').'.');
        }

        return null;
    }

    /** Redirect target for the report builder screen, so the screen runs the definition. */
    public static function query(array $definition): array
    {
        return [
            'dataset' => $definition['dataset'],
            'columns' => implode(',', $definition['columns']),
        ] + $definition['filters'];
    }

    private static function build(string $dataset, array $columns, array $filters, string $explanation): array
    {
        return ['dataset' => $dataset, 'columns' => $columns, 'filters' => $filters, 'explanation' => $explanation];
    }
}
