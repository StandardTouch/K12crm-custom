<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Parent-teacher conference day. */
class ConferenceEvent extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_conference_events';

    protected $guarded = [];

    protected $casts = [
        'event_date' => 'date',
        'cancelled_at' => 'datetime',
        'is_demo' => 'boolean',
    ];

    public function slots(): HasMany
    {
        return $this->hasMany(ConferenceSlot::class, 'event_id');
    }
}
