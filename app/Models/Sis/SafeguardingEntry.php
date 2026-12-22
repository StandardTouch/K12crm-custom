<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Phase 5 (SIS) wellbeing record. Table: sis_safeguarding_entries. Access is decided in App\Services\Sis\Wellbeing, Safeguarding or Clinic. */
class SafeguardingEntry extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_safeguarding_entries';

    protected $guarded = [];

    protected $casts = ['occurred_at' => 'datetime', 'review_on' => 'date', 'body' => 'encrypted'];
}
