<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One who/when/from/to row for a status change on a ticket or re-enrolment record. */
class StatusChange extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
