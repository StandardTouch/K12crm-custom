<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Parents log in through the 'parent' guard, using their guardian row.
 */
class Guardian extends Authenticatable
{
    use BelongsToSchool, Notifiable;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'is_primary' => 'boolean',
        'can_view' => 'boolean',
        'can_pay' => 'boolean',
        'is_demo' => 'boolean',
    ];

    public function family()
    {
        return $this->belongsTo(Family::class);
    }

    /** Students this guardian may see, in this school only. */
    public function visibleStudents()
    {
        return $this->family->students()->get();
    }
}
