<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class DiscountRule extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['needs_approval' => 'boolean', 'is_active' => 'boolean'];

    public const KINDS = ['sibling', 'staff', 'scholarship'];
}
