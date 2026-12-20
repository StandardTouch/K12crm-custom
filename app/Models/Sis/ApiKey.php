<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** A school's key for the SIS API. The plain key is shown once at creation; only its SHA-256 hash is kept. */
class ApiKey extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_api_keys';

    protected $guarded = [];

    protected $casts = [
        'last_used_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    protected $hidden = ['key_hash'];
}
