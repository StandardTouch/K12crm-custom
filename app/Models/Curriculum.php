<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Curriculum extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];

    public function grades()
    {
        return $this->hasMany(Grade::class);
    }
}
