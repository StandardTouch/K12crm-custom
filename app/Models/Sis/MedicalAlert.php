<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;

/** A medical alert on a student. visible_to decides who sees it: all_staff, teachers or medical_only. */
class MedicalAlert extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_medical_alerts';

    protected $guarded = [];

    protected $casts = [
        'active' => 'boolean', 'condition' => 'encrypted', 'medication' => 'encrypted',
        'instructions_en' => 'encrypted', 'instructions_ar' => 'encrypted',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }
}
