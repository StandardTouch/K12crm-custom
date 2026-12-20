<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** A parent's request for a letter or certificate. Approved and issued by the registrar. */
class LetterRequest extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_letter_requests';

    protected $guarded = [];

    protected $casts = ['decided_at' => 'datetime', 'issued_at' => 'datetime'];
}
