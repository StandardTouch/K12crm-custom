<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use BelongsToSchool;

    /** Statuses where money was received (less whatever was refunded). */
    public const COUNTED = ['Succeeded', 'PartiallyRefunded', 'Refunded'];

    public const REFUNDABLE = ['Succeeded', 'PartiallyRefunded'];

    protected $guarded = [];

    protected $casts = ['paid_at' => 'datetime'];

    public function refunds()
    {
        return $this->hasMany(Refund::class);
    }

    public function remainingRefundable(): int
    {
        return (int) $this->amount_minor - (int) $this->refunded_minor;
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }
}
