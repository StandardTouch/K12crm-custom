<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class WorkflowRun extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['log' => 'array'];

    public function workflow()
    {
        return $this->belongsTo(Workflow::class);
    }
}
