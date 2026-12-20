<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One student's code on one register. Lane B adds the change history. */
class AttendanceMark extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_attendance_marks';

    protected $guarded = [];

    protected $casts = [
        'minutes' => 'integer',
        'followed_up_at' => 'datetime',
    ];

    public function followedUpBy(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'followed_up_by');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(AttendanceMarkChange::class, 'mark_id')->orderBy('id');
    }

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
