<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class CreditNoteLine extends Model
{
    use BelongsToSchool;

    protected $guarded = [];
}
