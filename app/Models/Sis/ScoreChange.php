<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** History of one score: before and after, with the reason. Only created_at, no updates. */
class ScoreChange extends Model
{
    use BelongsToSchool;

    public const UPDATED_AT = null;

    protected $table = 'sis_score_changes';

    protected $guarded = [];

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
        'created_at' => 'datetime',
    ];
}
