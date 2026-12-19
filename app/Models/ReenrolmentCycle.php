<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class ReenrolmentCycle extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['opens_on' => 'date', 'closes_on' => 'date'];

    public function records()
    {
        return $this->hasMany(ReenrolmentRecord::class, 'cycle_id');
    }
}
