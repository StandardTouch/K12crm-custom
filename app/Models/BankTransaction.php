<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class BankTransaction extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['txn_date' => 'date'];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }
}
