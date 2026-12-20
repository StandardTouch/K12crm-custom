<?php

namespace App\Models\Sis;

use App\Models\Campus;
use App\Models\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Who to call first for a type of incident, per campus (or for the whole school when campus_id is empty). */
class EscalationContact extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_escalation_contacts';

    protected $guarded = [];

    public function campus()
    {
        return $this->belongsTo(Campus::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
