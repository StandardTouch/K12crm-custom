<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Appointment extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Keeps staff calendars in step with the booking. Changes that came from a calendar are not sent back.
        static::saved(fn (self $appointment) => \App\Services\CalendarSync::push($appointment));
        static::deleted(fn (self $appointment) => \App\Services\CalendarSync::remove($appointment));
    }

    public function campus()
    {
        return $this->belongsTo(Campus::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function subject()
    {
        return $this->morphTo();
    }
}
