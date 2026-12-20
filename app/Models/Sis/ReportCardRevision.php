<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** A kept copy of a report card before it was revised. Old revisions stay downloadable by staff. */
class ReportCardRevision extends Model
{
    use BelongsToSchool;

    public const UPDATED_AT = null;

    protected $table = 'sis_report_card_revisions';

    protected $guarded = [];

    protected $casts = [
        'data' => 'array',
        'revision' => 'integer',
        'created_at' => 'datetime',
    ];
}
