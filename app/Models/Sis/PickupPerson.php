<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;

/** A person who is not a guardian but may collect a child. The ID number is encrypted and never shown in full. */
class PickupPerson extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_pickup_people';

    protected $guarded = [];

    protected $casts = ['id_number' => 'encrypted', 'valid_from' => 'date', 'valid_to' => 'date', 'active' => 'boolean'];

    protected $hidden = ['id_number'];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }
}
