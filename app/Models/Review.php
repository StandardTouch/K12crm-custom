<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['scores' => 'array'];

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
