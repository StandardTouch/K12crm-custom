<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A parent's request that a child is away for some dates. Approved requests pre-fill the register with E. */
class AbsenceRequest extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['pending', 'approved', 'rejected'];

    public const SESSIONS = ['all', 'am', 'pm'];

    public const REASONS = ['sick', 'appointment', 'family', 'other'];

    protected $table = 'sis_absence_requests';

    protected $guarded = [];

    protected $casts = [
        'date_from' => 'date',
        'date_to' => 'date',
        'decided_at' => 'datetime',
        'is_demo' => 'boolean',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
