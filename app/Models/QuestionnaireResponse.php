<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class QuestionnaireResponse extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['answers' => 'array'];
}
