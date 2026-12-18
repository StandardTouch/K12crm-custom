<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Every inbound provider event is stored once (unique per school, provider and external id) before it is processed. */
class WebhookEvent extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['payload' => 'array', 'processed_at' => 'datetime'];
}
