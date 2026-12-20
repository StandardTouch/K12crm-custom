<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** A school's attendance code, such as P (present) or A (absent). Seeded per school on first use. */
class AttendanceCode extends Model
{
    use BelongsToSchool;

    public const CATEGORIES = ['present', 'absent', 'late', 'excused', 'early_departure'];

    protected $table = 'sis_attendance_codes';

    protected $guarded = [];

    protected $casts = [
        'counts_present' => 'boolean',
        'sort' => 'integer',
        'is_demo' => 'boolean',
    ];
}
