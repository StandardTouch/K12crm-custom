<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Guardian;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Per-child rights of a guardian (table sis_student_guardian). Used as the pivot of Student::guardians(). */
class StudentGuardian extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_student_guardian';

    protected $guarded = [];

    protected $casts = [
        'can_view' => 'boolean',
        'can_pickup' => 'boolean',
        'is_emergency' => 'boolean',
        'receives_reports' => 'boolean',
        'restricted' => 'boolean',
        'priority' => 'integer',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }
}
