<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** What the fee panel showed, with the source and the time it was read. */
class FeeSnapshot extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_fee_snapshots';

    protected $guarded = [];

    protected $casts = ['payload' => 'array', 'fetched_at' => 'datetime'];
}
