<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Student extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = [
        'date_of_birth' => 'date',
        'national_id' => 'encrypted',
        'passport_no' => 'encrypted',
        'is_demo' => 'boolean',
    ];

    protected $hidden = ['national_id', 'passport_no'];

    public function family()
    {
        return $this->belongsTo(Family::class);
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function applications()
    {
        return $this->hasMany(Application::class);
    }
}
