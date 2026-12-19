<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Grade extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    public function curriculum()
    {
        return $this->belongsTo(Curriculum::class);
    }
}
