<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Binds a staff user to one or more campuses (table campus_user). No rows for a user means all campuses. */
class CampusUser extends Model
{
    use BelongsToSchool;

    protected $table = 'campus_user';

    protected $guarded = [];
}
