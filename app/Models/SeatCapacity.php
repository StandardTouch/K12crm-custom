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

        // When the grade has sections, its seats are the sections' seats.
        $totals = \App\Services\Sections::totals($this->campus_id, $this->grade_id, (int) $this->academic_year);
        $max = $totals['max'] ?? $this->max_seats;
        $enrolled = $totals['enrolled'] ?? $this->enrolled;

        return max(0, $max - $enrolled - $active);
    }
}
