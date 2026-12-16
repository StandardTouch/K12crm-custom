<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Call extends Model
{
    use BelongsToSchool;

    protected $guarded = [];
}
