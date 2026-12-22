<?php

namespace App\Models\Sis;

use App\Models\Campus;
use App\Models\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One file sent (or to be sent) to an authority, its reference, outcome and reconciliation (SIS-18). */
class AuthoritySubmission extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['pending', 'accepted', 'rejected', 'needs_correction'];

    protected $table = 'sis_authority_submissions';

    protected $guarded = [];

    protected $casts = [
        'enrollment_ids' => 'array',
        'skipped_rows' => 'array',
        'rejected_enrollment_ids' => 'array',
        'submitted_at' => 'datetime',
        'reconciled_at' => 'datetime',
        'is_demo' => 'boolean',
    ];

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function reconciler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by');
    }
}
