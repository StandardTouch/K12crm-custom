<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Section extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = [
        'is_homeroom' => 'boolean',
    ];

    public function campus()
    {
        return $this->belongsTo(Campus::class);
    }

    public function grade()
    {
        return $this->belongsTo(Grade::class);
    }

    public function teacher()
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    /** The SIS academic year this section belongs to (null for admissions-only sections). */
    public function academicYear()
    {
        return $this->belongsTo(\App\Models\Sis\AcademicYear::class, 'academic_year_id');
    }

    public function room()
    {
        return $this->belongsTo(\App\Models\Sis\Room::class, 'room_id');
    }

    public function free(): int
    {
        return max(0, $this->max_seats - $this->enrolled);
    }
}
