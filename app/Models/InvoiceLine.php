<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class InvoiceLine extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['taxable' => 'boolean', 'decided_at' => 'datetime'];

    protected static function booted(): void
    {
        // Fallback when no tenant is set (webhook, job): copy the school from the invoice.
        static::creating(function (InvoiceLine $line) {
            if (empty($line->school_id) && $line->invoice_id) {
                $line->school_id = DB::table('invoices')->where('id', $line->invoice_id)->value('school_id');
            }
        });
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function discountRule()
    {
        return $this->belongsTo(DiscountRule::class);
    }

    public function scopeApplied($query)
    {
        return $query->where('status', 'applied');
    }
}
