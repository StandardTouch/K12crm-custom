<?php

namespace App\Models\Sis;

use App\Models\Campus;
use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One calendar day that differs from the normal working week. campus_id null = whole school. */
class CalendarDay extends Model
{
    use BelongsToSchool;

    public const TYPES = ['school', 'holiday', 'half_day', 'exam', 'event'];

    protected $table = 'sis_calendar_days';

    protected $guarded = [];

    protected $casts = [
        'date' => 'date',
        'is_demo' => 'boolean',
    ];

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(BellSchedule::class, 'bell_schedule_id');
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }
}
