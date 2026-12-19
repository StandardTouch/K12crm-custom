<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Sends new leads that match the rule to one of its officers, the least busy one who is not away. */
class AssignmentRule extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['officer_ids' => 'array', 'is_active' => 'boolean'];

    /** Whether a lead fits this rule. Empty fields match anything. */
    public function matches(Inquiry $lead): bool
    {
        return ($this->campus_id === null || (int) $this->campus_id === (int) $lead->campus_id)
            && ($this->grade_id === null || (int) $this->grade_id === (int) $lead->grade_id)
            && ($this->language === null || $this->language === $lead->language)
            && ($this->source === null || $this->source === $lead->source);
    }
}
