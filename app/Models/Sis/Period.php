<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One period (or break) in a bell schedule. Times are school local, stored as HH:MM:SS. */
class Period extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_periods';

    protected $guarded = [];

    protected $casts = [
        'is_break' => 'boolean',
        'is_demo' => 'boolean',
    ];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(BellSchedule::class, 'bell_schedule_id');
    }
}
