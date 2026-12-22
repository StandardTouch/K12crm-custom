<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class OfferStatusHistory extends Model
{
    use BelongsToSchool;

    protected $table = 'offer_status_histories';

    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
