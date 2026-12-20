<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Phase 5 (SIS) wellbeing record. Table: sis_medication_permissions. Access is decided in App\Services\Sis\Wellbeing, Safeguarding or Clinic. */
class MedicationPermission extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_medication_permissions';

    protected $guarded = [];

    protected $casts = ['signed_on' => 'date', 'valid_until' => 'date'];

    public function guardian()
    {
        return $this->belongsTo(\App\Models\Guardian::class);
    }
}
