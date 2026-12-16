<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class SeatReservation extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['expires_at' => 'datetime'];

    public function application()
    {
        return $this->belongsTo(Application::class);
    }
}
