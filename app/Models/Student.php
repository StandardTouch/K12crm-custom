<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Student extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = [
        'date_of_birth' => 'date',
        'national_id' => 'encrypted',
        'passport_no' => 'encrypted',
        'is_demo' => 'boolean',
        'legacy_ids' => 'array',
        'custom' => 'array',
    ];

    protected $hidden = ['national_id', 'passport_no'];

    public function family()
    {
        return $this->belongsTo(Family::class);
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function applications()
    {
        return $this->hasMany(Application::class);
    }

    /** Guardians of this child, with per-child rights (table sis_student_guardian). */
    public function guardians()
    {
        return $this->belongsToMany(Guardian::class, 'sis_student_guardian', 'student_id', 'guardian_id')
            ->withPivot(['relationship', 'can_view', 'can_pickup', 'is_emergency', 'receives_reports', 'restricted', 'priority'])
            ->withTimestamps();
    }

    public function enrollments()
    {
        return $this->hasMany(\App\Models\Sis\Enrollment::class)->orderByDesc('starts_on');
    }

    public function placements()
    {
        return $this->hasMany(\App\Models\Sis\SectionPlacement::class)->orderByDesc('starts_on');
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }
}
