<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class ApplicationForm extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = [
        'schema' => 'array',
        'is_demo' => 'boolean',
    ];
}
