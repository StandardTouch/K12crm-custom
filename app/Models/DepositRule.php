<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class DepositRule extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['refundable' => 'boolean'];

    public function grade()
    {
        return $this->belongsTo(Grade::class);
    }
}
