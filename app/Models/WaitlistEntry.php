<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class WaitlistEntry extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    public function application()
    {
        return $this->belongsTo(Application::class);
    }
}
