<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Section;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A staff user teaching or leading a section or class group for a date range. */
class StaffAssignment extends Model
{
    use BelongsToSchool;

    public const ROLES = ['teacher', 'co_teacher', 'homeroom', 'head'];

    protected $table = 'sis_staff_assignments';

    protected $guarded = [];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function classGroup(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class, 'class_group_id');
    }

    /** Scope: assignments that cover a date. */
    public function scopeOnDate($query, $date)
    {
        return $query->where('starts_on', '<=', $date)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $date));
    }
}
