<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class AiScheduledSend extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['send_at' => 'datetime', 'valid_until' => 'datetime'];

    public function channel() { return $this->belongsTo(AutopilotChannel::class, 'autopilot_channel_id'); }
}
