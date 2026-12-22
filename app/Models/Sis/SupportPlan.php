<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Phase 5 (SIS) wellbeing record. Table: sis_support_plans. Access is decided in App\Services\Sis\Wellbeing, Safeguarding or Clinic. */
class SupportPlan extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_support_plans';

    protected $guarded = [];

    protected $casts = ['goals' => 'array', 'review_on' => 'date', 'needs' => 'encrypted'];
}
