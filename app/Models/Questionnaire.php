<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** An assessment questionnaire built by the school. Once published, staff can record answers for applicants. */
class Questionnaire extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['questions' => 'array'];

    public function responses()
    {
        return $this->hasMany(QuestionnaireResponse::class);
    }
}
