<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A handoff that needs a person to decide: a possible existing student, or a missing field. */
class ReconciliationItem extends Model
{
    use BelongsToSchool;

    public const KINDS = ['student_match', 'sibling_clash', 'guardian_duplicate', 'missing_field'];

    protected $table = 'sis_reconciliation_items';

    protected $guarded = [];

    protected $casts = [
        'candidates' => 'array',
        'resolved_at' => 'datetime',
    ];

    public function handoff(): BelongsTo
    {
        return $this->belongsTo(Handoff::class, 'handoff_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
