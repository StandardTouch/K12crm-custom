<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A target mark for a student in a subject, optionally for one grading period. */
class StudentTarget extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_student_targets';

    protected $guarded = [];

    protected $casts = ['target_percent' => 'float'];

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }
}
