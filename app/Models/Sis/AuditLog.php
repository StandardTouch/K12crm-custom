<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** One row per important SIS write. Append only: rows are written by SisAudit and never updated. */
class AuditLog extends Model
{
    use BelongsToSchool;

    public const UPDATED_AT = null;

    protected $table = 'sis_audit_logs';

    protected $guarded = [];

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
        'created_at' => 'datetime',
    ];
}
