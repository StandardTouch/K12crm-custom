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

    protected $casts = ['occurred_at' => 'datetime', 'restricted' => 'boolean', 'description' => 'encrypted', 'actions' => 'encrypted',
        'closed_at' => 'datetime', 'escalated_at' => 'datetime', 'escalation_acknowledged_at' => 'datetime', 'parent_notified_at' => 'datetime'];

    public function escalatedTo()
    {
        return $this->belongsTo(User::class, 'escalated_to');
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function reporter()
    {
        return $this->belongsTo(User::class, 'reported_by');
    }
}
