<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One student's pick in a window. status chosen, waitlisted (over capacity) or withdrawn. */
class SubjectChoice extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['chosen', 'waitlisted', 'withdrawn'];

    protected $table = 'sis_subject_choices';

    protected $guarded = [];

    protected $casts = ['chosen_at' => 'datetime'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id');
    }

    public function window(): BelongsTo
    {
        return $this->belongsTo(SubjectWindow::class, 'window_id');
    }
}
