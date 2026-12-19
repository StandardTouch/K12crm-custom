<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class AlumniEvent extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['starts_at' => 'datetime', 'invites_sent_at' => 'datetime', 'rsvp_by' => 'date'];

    public function invites()
    {
        return $this->hasMany(AlumniEventInvite::class);
    }
}
