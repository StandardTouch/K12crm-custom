<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What the super admin (StandardTouch operator) did: school creation, SIS switch, entering a school. */
class PlatformAuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['details' => 'array', 'created_at' => 'datetime'];

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function school()
    {
        return $this->belongsTo(School::class, 'school_id');
    }
}
