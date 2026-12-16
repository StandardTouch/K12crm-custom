<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Campus extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['is_demo' => 'boolean'];
}
