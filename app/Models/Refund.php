<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** One row per refund of a payment. */
class Refund extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['refunded_at' => 'datetime', 'amount_minor' => 'integer'];

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
