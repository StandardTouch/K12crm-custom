<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Curriculum;
use App\Models\Grade;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A subject taught to one grade. Class groups run a course for a year. */
class Course extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_courses';

    protected $guarded = [];

    protected $casts = [
        'credits' => 'decimal:2',
        'is_mandatory' => 'boolean',
        'is_elective' => 'boolean',
        'is_demo' => 'boolean',
    ];

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class);
    }

    public function classGroups(): HasMany
    {
        return $this->hasMany(ClassGroup::class, 'course_id');
    }
}
