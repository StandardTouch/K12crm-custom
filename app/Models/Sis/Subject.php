<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subject extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_subjects';

    protected $guarded = [];

    protected $casts = [
        'is_core' => 'boolean',
        'is_demo' => 'boolean',
    ];

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class, 'subject_id');
    }
}
