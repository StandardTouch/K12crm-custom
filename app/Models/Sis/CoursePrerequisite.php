<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A course that needs another course passed first, with the mark needed. */
class CoursePrerequisite extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_course_prerequisites';

    protected $guarded = [];

    protected $casts = ['min_percent' => 'float'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id');
    }

    public function requires(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'requires_course_id');
    }
}
