<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** A CRM task that is shown on a staff member's calendar. */
class CalendarTaskLink extends Model
{
    use BelongsToSchool;

    protected $guarded = [];
}
