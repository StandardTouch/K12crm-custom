<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Phase 5 (SIS) engagement record. Table: sis_achievements. Access is decided in the matching service under App\Services\Sis. */
class Achievement extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_achievements';

    protected $guarded = [];

    protected $casts = ['occurred_on' => 'date', 'hours' => 'float'];

    public function student()
    {
        return $this->belongsTo(\App\Models\Student::class);
    }
}
