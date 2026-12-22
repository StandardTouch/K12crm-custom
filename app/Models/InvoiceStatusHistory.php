<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Who changed an invoice, payment, instalment or bank line, when, from what to what, and why. */
class InvoiceStatusHistory extends Model
{
    use BelongsToSchool;

    protected $table = 'invoice_status_histories';

    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
