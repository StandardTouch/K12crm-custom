<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class SeatCapacity extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    public function campus()
    {
        return $this->belongsTo(Campus::class);
    }

    public function grade()
    {
        return $this->belongsTo(Grade::class);
    }

    /** Available = max − enrolled − active reservations. */
    public function availableSeats(): int
    {
        $active = SeatReservation::where('seat_capacity_id', $this->id)
            ->where('status', 'Active')->where('expires_at', '>', now())->count();

        return max(0, $this->max_seats - $this->enrolled - $active);
    }
}
