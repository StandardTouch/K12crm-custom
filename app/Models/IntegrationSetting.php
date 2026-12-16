<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class IntegrationSetting extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['config' => 'encrypted:array'];
    protected $hidden = ['config'];
}
