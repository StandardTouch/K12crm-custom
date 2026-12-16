<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class ApplicationStatusHistory extends Model
{
    use BelongsToSchool;

    protected $table = 'application_status_histories';

    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
