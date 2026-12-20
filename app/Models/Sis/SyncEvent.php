<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** One outbox row for a write to or from an outside system. Retries reuse the idempotency key. */
class SyncEvent extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_sync_events';

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'attempts' => 'integer',
    ];
}
