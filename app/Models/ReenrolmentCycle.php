<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class ReenrolmentCycle extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['opens_on' => 'date', 'closes_on' => 'date', 'grade_ids' => 'array', 'closed_at' => 'datetime'];

    /** Open, and today (school time) is inside the window. */
    public function acceptsAnswers(): bool
    {
        $today = now(\App\Support\Tenant::school()?->timezone ?? config('app.timezone'))->toDateString();

        return $this->status === 'Open'
            && (! $this->opens_on || $this->opens_on->toDateString() <= $today)
            && (! $this->closes_on || $this->closes_on->toDateString() >= $today);
    }

    public function records()
    {
        return $this->hasMany(ReenrolmentRecord::class, 'cycle_id');
    }
}
