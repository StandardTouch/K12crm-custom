<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Section;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One register: a section (or class group) on one date for one session. Marks hang off it. */
class AttendanceRegister extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['open', 'submitted'];

    protected $table = 'sis_attendance_registers';

    protected $guarded = [];

    protected $casts = [
        'date' => 'date',
        'submitted_at' => 'datetime',
        'is_demo' => 'boolean',
    ];

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function takenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }

    public function marks(): HasMany
    {
        return $this->hasMany(AttendanceMark::class, 'register_id');
    }
}
