<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One year-end rollover from a year to the next. Items hold the proposed and chosen action per student. */
class RolloverRun extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_rollover_runs';

    protected $guarded = [];

    protected $casts = [
        'applied_at' => 'datetime',
        'finished_at' => 'datetime',
        'is_demo' => 'boolean',
    ];

    public function fromYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'from_year_id');
    }

    public function toYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'to_year_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RolloverItem::class, 'run_id');
    }
}
