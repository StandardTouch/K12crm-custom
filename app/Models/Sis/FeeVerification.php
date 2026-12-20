<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** A payment checked by finance by hand, with its reference and a note. */
class FeeVerification extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_fee_verifications';

    protected $guarded = [];

    protected $casts = ['verified_at' => 'datetime'];
}
