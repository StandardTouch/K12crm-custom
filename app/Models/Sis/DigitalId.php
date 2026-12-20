<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Phase 5 (SIS) engagement record. Table: sis_digital_ids. Access is decided in the matching service under App\Services\Sis. */
class DigitalId extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_digital_ids';

    protected $guarded = [];

    protected $casts = ['issued_at' => 'datetime', 'revoked_at' => 'datetime', 'version' => 'integer'];
}
