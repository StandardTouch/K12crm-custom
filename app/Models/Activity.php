<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Activity extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
