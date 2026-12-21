<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Shared values set by the super admin (one row per integration). Secrets are encrypted. Not tied to a school. */
class PlatformSetting extends Model
{
    protected $guarded = [];

    protected $casts = ['value' => 'encrypted:array'];
    protected $hidden = ['value'];
}
