<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** One staff member's calendar at Google or Microsoft. Tokens are stored encrypted. */
class CalendarConnection extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = [
        'access_token' => 'encrypted', 'refresh_token' => 'encrypted', 'expires_at' => 'datetime',
        'subscription_expires_at' => 'datetime', 'last_synced_at' => 'datetime',
    ];

    public function school()
    {
        return $this->belongsTo(School::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
