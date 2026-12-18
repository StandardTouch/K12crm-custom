<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Installment extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['due_on' => 'date'];
}
