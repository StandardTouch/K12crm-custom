<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class LeadForecast extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['positives' => 'array', 'blockers' => 'array', 'unknowns' => 'array', 'computed_at' => 'datetime'];

    public function inquiry()
    {
        return $this->belongsTo(Inquiry::class);
    }
}
