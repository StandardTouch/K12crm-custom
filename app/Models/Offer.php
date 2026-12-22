<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Offer extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = [
        'expires_on' => 'date',
        'sent_at' => 'datetime',
        'responded_at' => 'datetime',
    ];

    public function application()
    {
        return $this->belongsTo(Application::class);
    }

    public function conditions()
    {
        return $this->hasMany(OfferCondition::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OfferStatusHistory::class)->latest('id');
    }

    public function drafter()
    {
        return $this->belongsTo(User::class, 'drafted_by');
    }
}
