<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    /** Who or what the conversation is about. Named apart from the text column `subject`. */
    public function regarding()
    {
        return $this->morphTo('regarding', 'subject_type', 'subject_id');
    }
}
