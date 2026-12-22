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

    public function student()
    {
        return $this->belongsTo(\App\Models\Student::class);
    }

    public function guardian()
    {
        return $this->belongsTo(\App\Models\Guardian::class);
    }

    public function decider()
    {
        return $this->belongsTo(\App\Models\User::class, 'decided_by');
    }
}
