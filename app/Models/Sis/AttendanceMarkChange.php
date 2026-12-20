<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One amendment to a mark: who changed it, from which code to which, and why. Never edited. */
class AttendanceMarkChange extends Model
{
    use BelongsToSchool;

    public $timestamps = false;

    protected $table = 'sis_attendance_mark_changes';

    protected $guarded = [];

    protected $casts = ['created_at' => 'datetime'];

    public function mark(): BelongsTo
    {
        return $this->belongsTo(AttendanceMark::class, 'mark_id');
    }

    public function oldCode(): BelongsTo
    {
        return $this->belongsTo(AttendanceCode::class, 'old_code_id');
    }

    public function newCode(): BelongsTo
    {
        return $this->belongsTo(AttendanceCode::class, 'new_code_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
