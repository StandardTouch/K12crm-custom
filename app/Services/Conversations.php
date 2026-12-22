<?php

namespace App\Services;

use App\Models\Alumnus;
use App\Models\Application;
use App\Models\Document;
use App\Models\Family;
use App\Models\Inquiry;
use App\Models\Installment;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\Offer;
use App\Models\Student;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The inbox grouped by conversation: one per linked record, or one per address when unlinked.
 * Every query goes through BelongsToSchool, so another school's key finds nothing.
 */
class Conversations
{
    public const TYPES = [
        'inquiry' => Inquiry::class, 'application' => Application::class, 'family' => Family::class,
        'student' => Student::class, 'ticket' => Ticket::class, 'alumnus' => Alumnus::class,
        'invoice' => Invoice::class, 'document' => Document::class, 'offer' => Offer::class,
        'installment' => Installment::class,
    ];

    public static function key(?string $type, ?int $id, ?string $address): string
    {
        return $type ? array_search($type, self::TYPES, true).':'.$id : 'addr:'.$address;
    }

    public static function scope(Builder $query, string $key): Builder
    {
        [$type, $rest] = array_pad(explode(':', $key, 2), 2, '');
        if ($type === 'addr') {
            return $query->whereNull('subject_type')->where('to_address', $rest);
        }
        abort_unless(isset(self::TYPES[$type]), 404);

        return $query->where('subject_type', self::TYPES[$type])->where('subject_id', (int) $rest);
    }

    public static function list(string $channel, string $filter, User $user): LengthAwarePaginator
    {
        $query = Message::where('channel', $channel)
            ->where(fn ($w) => $w->whereNull('subject_type')->orWhereIn('subject_type', array_values(self::TYPES)));

        if ($filter === 'failed') {
            $query->whereIn('status', Message::FAILED_STATUSES);
        } elseif ($filter === 'unlinked') {
            $query->whereNull('subject_type');
        } elseif ($filter === 'mine') {
            $query->where(function ($w) use ($user) {
                foreach ([Inquiry::class, Application::class, Ticket::class] as $class) {
                    $w->orWhere(fn ($a) => $a->where('subject_type', $class)
                        ->whereIn('subject_id', $class::where('assignee_id', $user->id)->select('id')));
                }
            });
        }

        $page = $query
            ->selectRaw('subject_type, subject_id, CASE WHEN subject_type IS NULL THEN to_address ELSE NULL END AS addr, MAX(id) AS last_id, COUNT(*) AS n, SUM(CASE WHEN status IN (\'Failed\',\'Not configured\') THEN 1 ELSE 0 END) AS failed')
            ->groupBy('subject_type', 'subject_id', 'addr')
            ->reorder()->orderByDesc('last_id')
            ->paginate(30)->withQueryString();

        $rows = collect($page->items());
        $last = Message::whereIn('id', $rows->pluck('last_id'))->get()->keyBy('id');
        $records = [];
        foreach ($rows->whereNotNull('subject_type')->groupBy('subject_type') as $class => $group) {
            $records[$class] = $class::whereIn('id', $group->pluck('subject_id'))->get()->keyBy('id');
        }

        return $page->through(function ($row) use ($last, $records) {
            $message = $last[$row->last_id];
            $record = $row->subject_type ? ($records[$row->subject_type][$row->subject_id] ?? null) : null;

            return [
                'key' => self::key($row->subject_type, $row->subject_id ? (int) $row->subject_id : null, $row->addr),
                'label' => self::label($row->subject_type, $record, $row->subject_id, $row->addr),
                'url' => self::url($record),
                'lastBody' => Str::limit($message->body, 80),
                'lastAt' => $message->created_at->format('d M H:i'),
                'lastDirection' => $message->direction,
                'lastStatusKey' => Message::statusKey($message->status),
                'count' => (int) $row->n,
                'failed' => (int) $row->failed,
            ];
        });
    }

    public static function thread(string $channel, string $key): Collection
    {
        $messages = self::scope(Message::where('channel', $channel), $key)->latest('id')->limit(100)->get()->reverse()->values();
        abort_if($messages->isEmpty(), 404);

        return $messages;
    }

    /** @return array{subject: ?Model, to: ?string} */
    public static function resolve(string $channel, string $key): array
    {
        [$type, $id] = array_pad(explode(':', $key, 2), 2, '');
        $messages = self::thread($channel, $key);
        $subject = $type === 'addr' ? null : self::TYPES[$type]::findOrFail((int) $id);

        return ['subject' => $subject, 'to' => $messages->whereNotNull('to_address')->last()?->to_address];
    }

    public static function matchContact(string $channel, string $to): ?Model
    {
        return Inquiry::where($channel === 'email' ? 'email' : 'phone', $to)->latest('id')->first()
            ?? Family::where($channel === 'email' ? 'primary_email' : 'primary_phone', $to)->first();
    }

    public static function label(?string $type, ?Model $record, $id, ?string $address): string
    {
        if (! $type) {
            return (string) $address;
        }
        $label = match (true) {
            $record instanceof Inquiry => $record->parent_name.' ('.$record->ref_no.')',
            $record instanceof Application => $record->family?->name.' ('.$record->ref_no.')',
            $record instanceof Family, $record instanceof Alumnus => $record->name,
            $record instanceof Student => $record->fullName(),
            $record instanceof Ticket => $record->ref_no,
            $record instanceof Invoice => $record->number,
            default => null,
        };

        return $label ?: class_basename($type).' #'.$id;
    }

    public static function url(?Model $record): ?string
    {
        return match (true) {
            $record instanceof Inquiry => '/inquiries/'.$record->id,
            $record instanceof Application => '/applications/'.$record->id,
            $record instanceof Ticket => '/support/'.$record->id,
            default => null,
        };
    }
}
