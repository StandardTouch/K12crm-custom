<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Who collected a child at the gate. */
class PickupRelease extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_pickup_releases';

    protected $guarded = [];

    protected $casts = ['released_at' => 'datetime'];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function pickupPerson()
    {
        return $this->belongsTo(PickupPerson::class, 'pickup_person_id');
    }

    public function guardian()
    {
        return $this->belongsTo(Guardian::class);
    }

    public function releasedBy()
    {
        return $this->belongsTo(User::class, 'released_by');
    }
}
