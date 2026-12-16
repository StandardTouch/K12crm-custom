<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class TagSuggestion extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['evidence' => 'array'];

    public function tag() { return $this->belongsTo(Tag::class); }
}
