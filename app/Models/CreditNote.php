<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class CreditNote extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['issued_at' => 'datetime'];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function lines()
    {
        return $this->hasMany(CreditNoteLine::class);
    }
}
