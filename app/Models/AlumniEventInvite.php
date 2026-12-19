<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class AlumniEventInvite extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = [
        'invited_at' => 'datetime', 'opened_at' => 'datetime', 'registered_at' => 'datetime',
        'declined_at' => 'datetime', 'attended_at' => 'datetime',
    ];

    public function alumnus()
    {
        return $this->belongsTo(Alumnus::class, 'alumnus_id');
    }

    public function event()
    {
        return $this->belongsTo(AlumniEvent::class, 'alumni_event_id');
    }

    /** One word for the list: attended, registered, declined, opened, invited or not yet invited. */
    public function status(): string
    {
        return match (true) {
            (bool) $this->attended_at => 'Attended',
            (bool) $this->registered_at => 'Registered',
            (bool) $this->declined_at => 'Declined',
            (bool) $this->opened_at => 'Opened',
            (bool) $this->invited_at => 'Invited',
            default => 'Not invited',
        };
    }
}
