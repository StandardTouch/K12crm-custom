<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class MarketingCampaign extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['event_date' => 'date', 'closed_at' => 'datetime'];
}
