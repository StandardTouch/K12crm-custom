<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class AdmissionStage extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['is_system' => 'boolean', 'ended' => 'boolean', 'active' => 'boolean', 'notify_parent' => 'boolean'];
}
