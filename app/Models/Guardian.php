<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Parents log in through the 'parent' guard, using their guardian row.
 */
class Guardian extends Authenticatable
{
    use BelongsToSchool, Notifiable;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'is_primary' => 'boolean',
        'can_view' => 'boolean',
        'can_pay' => 'boolean',
        'is_demo' => 'boolean',
    ];

    public function family()
    {
        return $this->belongsTo(Family::class);
    }

    /** Children linked to this guardian with per-child rights (table sis_student_guardian). */
    public function students()
    {
        return $this->belongsToMany(Student::class, 'sis_student_guardian', 'guardian_id', 'student_id')
            ->withPivot(['relationship', 'can_view', 'can_pickup', 'is_emergency', 'receives_reports', 'restricted', 'priority'])
            ->withTimestamps();
    }

    /** Students this guardian may see, in this school only: per-child rights once SIS is on. */
    public function visibleStudents()
    {
        return $this->family->students()->get()->filter(fn (Student $s) => \App\Services\Sis\SisPolicy::canSeeStudent($this, $s))->values();
    }

    /** Ids of the children this guardian may see (use in queries). */
    public function visibleStudentIds(): array
    {
        return $this->visibleStudents()->pluck('id')->all();
    }
}
