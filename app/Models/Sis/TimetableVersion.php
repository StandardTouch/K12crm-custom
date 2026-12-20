<?php

namespace App\Models\Sis;

use App\Models\Campus;
use App\Models\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One timetable for a campus and year. Only one version per campus is published for any date. */
class TimetableVersion extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['draft', 'approved', 'published', 'archived'];

    protected $table = 'sis_timetable_versions';

    protected $guarded = [];

    protected $casts = [
        'cycle_days' => 'integer',
        'cycle_starts_on' => 'date',
        'effective_from' => 'date',
        'effective_to' => 'date',
        'approved_at' => 'datetime',
        'published_at' => 'datetime',
        'is_demo' => 'boolean',
    ];

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function slots(): HasMany
    {
        return $this->hasMany(TimetableSlot::class, 'version_id');
    }

    /** Scope: published versions whose date range covers a date. */
    public function scopeCoveringDate($query, $date)
    {
        return $query->where('status', 'published')
            ->where(fn ($q) => $q->whereNull('effective_from')->orWhere('effective_from', '<=', $date))
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date));
    }
}
