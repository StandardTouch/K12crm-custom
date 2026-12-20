<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Phase 5 (SIS) wellbeing record. Table: sis_immunizations. Access is decided in App\Services\Sis\Wellbeing, Safeguarding or Clinic. */
class Immunization extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_immunizations';

    protected $guarded = [];

    protected $casts = ['given_on' => 'date', 'expires_on' => 'date'];
}
