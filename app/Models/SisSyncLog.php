<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class SisSyncLog extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['payload' => 'array'];
}
