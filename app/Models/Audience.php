<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Audience extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['filters' => 'array'];
}
