<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/**
 * One row each time someone opens a sensitive field. Uses the sensitive_access_logs table from the core
 * migration: subject_type/subject_id point at the record, field is the form field key.
 */
class SensitiveAccessLog extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    public const SUBJECT_APPLICATION = 'application';

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function application()
    {
        return $this->belongsTo(Application::class, 'subject_id');
    }
}
