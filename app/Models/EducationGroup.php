<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EducationGroup extends Model
{
    protected $guarded = [];

    protected $casts = ['is_demo' => 'boolean'];
}
