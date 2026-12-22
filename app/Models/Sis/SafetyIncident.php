<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** One row in the restricted incident log. Only safety and safeguarding staff see it. */
class SafetyIncident extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_safety_incidents';

    protected $guarded = [];

    protected $casts = ['occurred_at' => 'datetime', 'restricted' => 'boolean', 'description' => 'encrypted', 'actions' => 'encrypted'];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function reporter()
    {
        return $this->belongsTo(User::class, 'reported_by');
    }
}
