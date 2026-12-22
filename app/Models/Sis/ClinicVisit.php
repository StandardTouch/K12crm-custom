<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Phase 5 (SIS) wellbeing record. Table: sis_clinic_visits. Access is decided in App\Services\Sis\Wellbeing, Safeguarding or Clinic. */
class ClinicVisit extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_clinic_visits';

    protected $guarded = [];

    protected $casts = ['visited_at' => 'datetime', 'sent_home' => 'boolean', 'guardian_notified_at' => 'datetime', 'reason' => 'encrypted', 'treatment' => 'encrypted', 'medication_given' => 'encrypted'];
}
