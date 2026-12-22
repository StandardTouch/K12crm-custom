<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Alumnus extends Model
{
    use BelongsToSchool;

    protected $table = 'alumni';

    protected $guarded = [];

    protected $casts = ['contact_consent' => 'boolean', 'consent_at' => 'datetime'];
}
