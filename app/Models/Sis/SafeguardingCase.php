<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Phase 5 (SIS) wellbeing record. Table: sis_safeguarding_cases. Access is decided in App\Services\Sis\Wellbeing, Safeguarding or Clinic. */
class SafeguardingCase extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_safeguarding_cases';

    protected $guarded = [];

    protected $casts = ['opened_on' => 'date', 'closed_on' => 'date', 'summary' => 'encrypted'];

    public function entries()
    {
        return $this->hasMany(SafeguardingEntry::class, 'case_id');
    }

    public function lead()
    {
        return $this->belongsTo(\App\Models\User::class, 'lead_user_id');
    }

    public function student()
    {
        return $this->belongsTo(\App\Models\Student::class);
    }
}
