<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class ReenrolmentRecord extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['sent_at' => 'datetime', 'responded_at' => 'datetime', 'last_reminded_at' => 'datetime', 'needs_transport' => 'boolean'];

    public const STATUSES = ['Not sent', 'Sent', 'Confirmed', 'Not returning', 'Undecided'];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function family()
    {
        return $this->belongsTo(Family::class);
    }

    public function cycle()
    {
        return $this->belongsTo(ReenrolmentCycle::class, 'cycle_id');
    }

    public function statusChanges()
    {
        return $this->morphMany(\App\Models\StatusChange::class, 'subject')->latest('id');
    }
}
