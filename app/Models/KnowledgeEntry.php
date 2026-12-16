<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class KnowledgeEntry extends Model
{
    use BelongsToSchool;

    protected $guarded = [];
}
