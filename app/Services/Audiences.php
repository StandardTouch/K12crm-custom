<?php

namespace App\Services;

use App\Models\Audience;
use App\Models\ContactPreference;
use App\Models\Family;
use App\Models\Inquiry;
use Illuminate\Database\Eloquent\Builder;

/**
 * Saved audiences of leads, filtered on the same whitelisted columns as the report builder.
 * Leads who have enrolled or been lost are never in an audience. Opt-outs are counted in the
 * preview, and they are skipped again at send time.
 */
class Audiences
{
    public const FILTERS = ['source', 'status'];
    /** Family audiences filter on the stage of an application, and on whether an invoice is unpaid. */
    public const FAMILY_FILTERS = ['stage', 'outstanding'];
    public const ENTITIES = ['inquiries', 'families'];
    public const CLOSED = ['Enrolled', 'Lost'];

    /** The leads (or families) an audience matches, before opt-outs. */
    public static function query(array $filters, string $entity = 'inquiries'): Builder
    {
        if ($entity === 'families') {
            $query = Family::query();
            if (! empty($filters['stage'])) {
                $query->whereHas('applications', fn ($q) => $q->where('stage', $filters['stage']));
            }
            if (! empty($filters['outstanding'])) {
                $query->whereHas('applications.invoices', fn ($q) => $q->whereIn('status', \App\Models\Invoice::OPEN));
            }

            return $query;
        }

        $query = Inquiry::query()->whereNotIn('status', self::CLOSED);

        foreach (self::FILTERS as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        return $query;
    }

    /** @return array{matching: int, with_phone: int, with_email: int, opted_out: int} */
    public static function preview(array $filters, string $entity = 'inquiries'): array
    {
        [$phone, $email] = $entity === 'families' ? ['primary_phone', 'primary_email'] : ['phone', 'email'];
        $rows = self::query($filters, $entity)->get([$phone, $email]);
        $optedOut = ContactPreference::pluck('contact')->flip();

        return [
            'matching' => $rows->count(),
            'with_phone' => $rows->whereNotNull($phone)->count(),
            'with_email' => $rows->whereNotNull($email)->count(),
            'opted_out' => $rows->filter(fn ($r) => $optedOut->has($r->{$phone}) || $optedOut->has($r->{$email}))->count(),
        ];
    }

    public static function clean(array $input): array
    {
        return collect(array_merge(self::FILTERS, self::FAMILY_FILTERS))->mapWithKeys(fn ($f) => [$f => trim((string) ($input[$f] ?? '')) ?: null])
            ->filter()->all();
    }

    public static function forBroadcast(Audience $audience): Builder
    {
        return self::query($audience->filters ?? [], $audience->entity ?? 'inquiries');
    }
}
