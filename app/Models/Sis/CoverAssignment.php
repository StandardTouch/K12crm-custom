<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A one-day cover: another teacher takes a slot for a teacher who is away. */
class CoverAssignment extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_cover_assignments';

    protected $guarded = [];

    protected $casts = ['date' => 'date'];

    public function slot(): BelongsTo
    {
        return $this->belongsTo(TimetableSlot::class, 'slot_id');
    }

    public function absentUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'absent_user_id');
    }

    public function coverUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cover_user_id');
    }
}
