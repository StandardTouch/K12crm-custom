<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class LeadMemory extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['evidence' => 'array'];
}
