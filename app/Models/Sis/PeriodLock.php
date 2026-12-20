<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A grading period locked for one class group (class_group_id set) or for the whole school (null). */
class PeriodLock extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_period_locks';

    protected $guarded = [];

    protected $casts = [
        'locked_at' => 'datetime',
        'is_demo' => 'boolean',
    ];

    public function period(): BelongsTo
    {
        return $this->belongsTo(GradingPeriod::class, 'grading_period_id');
    }

    public function lockedBy(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'locked_by');
    }
}
