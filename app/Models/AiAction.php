<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class AiAction extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['fields_sent' => 'array', 'input_refs' => 'array', 'cost' => 'decimal:6'];
}
