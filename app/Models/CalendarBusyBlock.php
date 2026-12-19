<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** A busy time from a staff member's own calendar (not one of our appointments). Blocks booking slots. */
class CalendarBusyBlock extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
}
