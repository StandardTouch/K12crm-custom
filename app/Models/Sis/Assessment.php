<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An assessment (quiz, homework, exam) in one class group for one grading period. Weight feeds the term mark. */
class Assessment extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_assessments';

    protected $guarded = [];

    protected $casts = [
        'weight' => 'float',
        'max_score' => 'float',
        'due_on' => 'date',
        'allow_over_max' => 'boolean',
        'is_demo' => 'boolean',
    ];

    public function classGroup(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class, 'class_group_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(GradingPeriod::class, 'grading_period_id');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(AssessmentScore::class, 'assessment_id');
    }
}
