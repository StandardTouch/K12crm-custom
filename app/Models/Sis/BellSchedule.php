<?php

namespace App\Models\Sis;

use App\Models\Campus;
use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A bell schedule: the periods of a normal, Ramadan, exam or half day. campus_id null = whole school. */
class BellSchedule extends Model
{
    use BelongsToSchool;

    public const KINDS = ['normal', 'ramadan', 'exam', 'half_day'];

    protected $table = 'sis_bell_schedules';

    protected $guarded = [];

    protected $casts = [
        'effective_from' => 'date',
        'effective_to' => 'date',
        'is_default' => 'boolean',
        'is_demo' => 'boolean',
    ];

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function periods(): HasMany
    {
        return $this->hasMany(Period::class, 'bell_schedule_id')->orderBy('sort')->orderBy('starts_at');
    }
}
