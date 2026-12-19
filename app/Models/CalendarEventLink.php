<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Which external event belongs to which appointment, for one connection. */
class CalendarEventLink extends Model
{
    use BelongsToSchool;

    protected $guarded = [];
}
