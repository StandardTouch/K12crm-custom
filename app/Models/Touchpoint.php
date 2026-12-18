<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Touchpoint extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['touched_at' => 'datetime'];
}
