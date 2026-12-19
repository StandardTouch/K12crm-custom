<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class TicketMessage extends Model
{
    use BelongsToSchool;

    protected $guarded = [];
}
