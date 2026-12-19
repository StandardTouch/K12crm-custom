<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Rubric extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['criteria' => 'array', 'is_active' => 'boolean'];

    public function grade()
    {
        return $this->belongsTo(Grade::class);
    }
}
