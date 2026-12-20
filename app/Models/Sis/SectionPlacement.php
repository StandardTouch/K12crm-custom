<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Section;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student in a section for a date range. A move closes one row and opens another, so history stays. */
class SectionPlacement extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_section_placements';

    protected $guarded = [];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'enrollment_id');
    }

    /** Scope: placements that cover a date. */
    public function scopeOnDate($query, $date)
    {
        return $query->where('starts_on', '<=', $date)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $date));
    }
}
