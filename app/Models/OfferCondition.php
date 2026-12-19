<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class OfferCondition extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['due_on' => 'date', 'met_at' => 'datetime'];

    public function offer()
    {
        return $this->belongsTo(Offer::class);
    }

    /** Met by evidence, or waived by a manager with a reason. */
    public function isSatisfied(): bool
    {
        return $this->met_at !== null || filled($this->override_reason);
    }
}
