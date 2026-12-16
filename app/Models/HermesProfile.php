<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class HermesProfile extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['api_key' => 'encrypted', 'verified_at' => 'datetime'];
    protected $hidden = ['api_key'];
}
