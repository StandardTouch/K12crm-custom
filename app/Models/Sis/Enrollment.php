<?php

namespace App\Models\Sis;

use App\Models\Application;
use App\Models\Campus;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Grade;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One student's place in a school year at a campus and grade. One per application (application_id is unique). */
class Enrollment extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['pending', 'active', 'withdrawn', 'transferred', 'graduated', 'completed'];

    public const SOURCES = ['crm', 'direct', 'import'];

    protected $table = 'sis_enrollments';

    protected $guarded = [];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'is_demo' => 'boolean',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function placements(): HasMany
    {
        return $this->hasMany(SectionPlacement::class, 'enrollment_id')->orderBy('starts_on');
    }
}
