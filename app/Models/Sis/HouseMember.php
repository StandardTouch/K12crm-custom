<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Phase 5 (SIS) engagement record. Table: sis_house_members. Access is decided in the matching service under App\Services\Sis. */
class HouseMember extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_house_members';

    protected $guarded = [];

    public function house()
    {
        return $this->belongsTo(House::class, 'house_id');
    }
}
