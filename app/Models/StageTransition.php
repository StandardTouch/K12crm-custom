<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class StageTransition extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    public $timestamps = false;
}
