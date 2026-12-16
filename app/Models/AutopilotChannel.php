<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class AutopilotChannel extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['allowed_actions' => 'array', 'expires_at' => 'datetime'];

    public function inquiry() { return $this->belongsTo(Inquiry::class); }
}
