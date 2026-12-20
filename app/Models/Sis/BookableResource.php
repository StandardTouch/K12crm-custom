<?php

namespace App\Models\Sis;

use App\Models\Campus;
use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A room or a piece of equipment that staff can book. A room linked to a timetable room also clashes with lessons. */
class BookableResource extends Model
{
    use BelongsToSchool;

    public const KINDS = ['room', 'equipment'];

    protected $table = 'sis_bookable_resources';

    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean', 'is_demo' => 'boolean'];

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'resource_id');
    }
}
