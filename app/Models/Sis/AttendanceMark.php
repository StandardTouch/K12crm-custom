<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One student's code on one register. Lane B adds the change history. */
class AttendanceMark extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_attendance_marks';

    protected $guarded = [];

    protected $casts = ['minutes' => 'integer'];

    public function register(): BelongsTo
    {
        return $this->belongsTo(AttendanceRegister::class, 'register_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function code(): BelongsTo
    {
        return $this->belongsTo(AttendanceCode::class, 'code_id');
    }
}
