<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Workflow extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = [
        'actions' => 'array',
        'is_active' => 'boolean',
    ];
}
