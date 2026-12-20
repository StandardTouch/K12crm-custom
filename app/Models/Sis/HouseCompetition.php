<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Phase 5 (SIS) engagement record. Table: sis_house_competitions. Access is decided in the matching service under App\Services\Sis. */
class HouseCompetition extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_house_competitions';

    protected $guarded = [];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date'];
}
