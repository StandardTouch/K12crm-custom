<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Phase 5 (SIS) wellbeing record. Table: sis_behaviour_records. Access is decided in App\Services\Sis\Wellbeing, Safeguarding or Clinic. */
class BehaviourRecord extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_behaviour_records';

    protected $guarded = [];

    protected $casts = ['occurred_on' => 'date', 'family_contacted' => 'boolean', 'voided_at' => 'datetime'];
}
