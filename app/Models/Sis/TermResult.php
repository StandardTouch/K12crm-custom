<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A computed term mark for one student in one class group. rule_version says how it was computed. */
class TermResult extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_term_results';

    protected $guarded = [];

    protected $casts = [
        'percent' => 'float',
        'points' => 'float',
        'computed_at' => 'datetime',
        'is_demo' => 'boolean',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function classGroup(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class, 'class_group_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(GradingPeriod::class, 'grading_period_id');
    }
}
