<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A request to change a score after its period is locked. Approved by someone with sis_grades.correct. */
class ScoreCorrection extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['pending', 'approved', 'rejected'];

    protected $table = 'sis_score_corrections';

    protected $guarded = [];

    protected $casts = [
        'old_value' => 'float',
        'new_value' => 'float',
        'decided_at' => 'datetime',
    ];

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class, 'assessment_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
