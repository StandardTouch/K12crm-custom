<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One student's result on one assessment. status scored|missing|exempt|absent|excused.
 * Only scored rows count toward a score; absent counts as zero only when the school says so.
 */
class AssessmentScore extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['scored', 'missing', 'exempt', 'absent', 'excused'];

    protected $table = 'sis_assessment_scores';

    protected $guarded = [];

    protected $casts = [
        'score' => 'float',
        'rubric' => 'array',
        'version' => 'integer',
    ];

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class, 'assessment_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
