<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Phase 5 (SIS) engagement record. Table: sis_houses. Access is decided in the matching service under App\Services\Sis. */
class House extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_houses';

    protected $guarded = [];

    public function members()
    {
        return $this->hasMany(HouseMember::class, 'house_id');
    }
}
