<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Phase 5 (SIS) wellbeing record. Table: sis_support_plan_access. Access is decided in App\Services\Sis\Wellbeing, Safeguarding or Clinic. */
class SupportPlanAccess extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_support_plan_access';

    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class);
    }
}
