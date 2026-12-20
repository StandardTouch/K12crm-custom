<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One lesson in a timetable version: a class group, in a period, on a cycle day, in a room, with a teacher. */
class TimetableSlot extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_timetable_slots';

    protected $guarded = [];

    protected $casts = [
        'day' => 'integer',
        'extra_room_ids' => 'array',
        'is_double' => 'boolean',
    ];

    public function version(): BelongsTo
    {
        return $this->belongsTo(TimetableVersion::class, 'version_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class, 'period_id');
    }

    public function classGroup(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class, 'class_group_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
