<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class DocumentType extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = [
        'is_confidential' => 'boolean',
        'requires_expiry' => 'boolean',
    ];
}
