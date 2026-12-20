<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Student;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/** A student's login to the student portal (guard "student"). One per student; the username is the student number. */
class StudentAccount extends Authenticatable
{
    use BelongsToSchool, Notifiable;

    protected $table = 'sis_student_accounts';

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['enabled' => 'boolean', 'last_login_at' => 'datetime'];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }
}
