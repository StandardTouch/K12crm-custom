<?php

namespace App\Models\Sis;

use App\Models\Campus;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Section;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A teaching group: one course for one year, optionally tied to a section. */
class ClassGroup extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_class_groups';

    protected $guarded = [];

    protected $casts = ['is_demo' => 'boolean'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(ClassGroupMember::class, 'class_group_id');
    }
}
