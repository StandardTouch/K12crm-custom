<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Guardian;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One student's answer to a consent form, with the typed name, time and IP of the signature. */
class ConsentResponse extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_consent_responses';

    protected $guarded = [];

    protected $casts = [
        'signed_at' => 'datetime',
        'last_chased_at' => 'datetime',
    ];

    public function form(): BelongsTo
    {
        return $this->belongsTo(ConsentForm::class, 'form_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }
}
