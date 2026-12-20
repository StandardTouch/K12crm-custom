<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One bookable conference time with one teacher. */
class ConferenceSlot extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_conference_slots';

    protected $guarded = [];

    protected $casts = [
        'booked_at' => 'datetime',
        'reminded_at' => 'datetime',
        'is_demo' => 'boolean',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(ConferenceEvent::class, 'event_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }
}
