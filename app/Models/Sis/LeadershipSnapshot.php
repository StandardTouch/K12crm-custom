<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** A saved copy of the key numbers at a point in time. Frozen, never edited. */
class LeadershipSnapshot extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_leadership_snapshots';

    protected $guarded = [];

    protected $casts = ['payload' => 'array', 'taken_at' => 'datetime'];
}
