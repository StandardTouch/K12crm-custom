<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EducationGroup extends Model
{
    protected $guarded = [];

    protected $casts = ['is_demo' => 'boolean'];

    public function schools(): HasMany
    {
        return $this->hasMany(School::class);
    }

    public function admins(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'education_group_admins')->withPivot('added_by')->withTimestamps();
    }
}
