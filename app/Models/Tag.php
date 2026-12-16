<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Tag extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['is_factual' => 'boolean', 'ai_can_apply' => 'boolean'];
}
