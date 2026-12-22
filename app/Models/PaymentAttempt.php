<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** One row per card checkout a parent opens (fake or HyperPay). The checkout id is the idempotency key. */
class PaymentAttempt extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['amount_minor' => 'integer', 'paid_minor' => 'integer'];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }
}
