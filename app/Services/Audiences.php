<?php

namespace App\Services;

use App\Models\Audience;
use App\Models\ContactPreference;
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
    public const CLOSED = ['Enrolled', 'Lost'];

    /** The leads an audience matches, before opt-outs. */
    public static function query(array $filters): Builder
    {
        $query = Inquiry::query()->whereNotIn('status', self::CLOSED);

        foreach (self::FILTERS as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        return $query;
    }

    /** @return array{matching: int, with_phone: int, with_email: int, opted_out: int} */
    public static function preview(array $filters): array
    {
        $leads = self::query($filters)->get(['phone', 'email']);
        $optedOut = ContactPreference::pluck('contact')->flip();

        return [
            'matching' => $leads->count(),
            'with_phone' => $leads->whereNotNull('phone')->count(),
            'with_email' => $leads->whereNotNull('email')->count(),
            'opted_out' => $leads->filter(fn ($l) => $optedOut->has($l->phone) || $optedOut->has($l->email))->count(),
        ];
    }

    public static function clean(array $input): array
    {
        return collect(self::FILTERS)->mapWithKeys(fn ($f) => [$f => trim((string) ($input[$f] ?? '')) ?: null])
            ->filter()->all();
    }

    public static function forBroadcast(Audience $audience): Builder
    {
        return self::query($audience->filters ?? []);
    }
}
