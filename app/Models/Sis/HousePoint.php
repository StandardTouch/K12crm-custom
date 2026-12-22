<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Phase 5 (SIS) engagement record. Table: sis_house_points. Access is decided in the matching service under App\Services\Sis. */
class HousePoint extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_house_points';

    protected $guarded = [];

    protected $casts = ['awarded_on' => 'date', 'voided_at' => 'datetime'];
}
