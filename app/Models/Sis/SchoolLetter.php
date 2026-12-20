<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A letter from the school to one student's family, bilingual, rendered to PDF on request. */
class SchoolLetter extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_school_letters';

    protected $guarded = [];

    protected $casts = [
        'issued_on' => 'date',
        'is_demo' => 'boolean',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
