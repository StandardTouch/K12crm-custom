<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class ReportSchedule extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['recipients' => 'array', 'is_active' => 'boolean', 'next_run_at' => 'datetime', 'last_run_at' => 'datetime'];

    public function savedReport()
    {
        return $this->belongsTo(SavedReport::class);
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function runs()
    {
        return $this->hasMany(ReportScheduleRun::class);
    }
}
