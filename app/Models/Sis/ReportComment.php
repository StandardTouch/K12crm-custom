<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A teacher comment (one per subject) or the homeroom comment (class_group_id null), in English and Arabic. */
class ReportComment extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_report_comments';

    protected $guarded = [];

    protected $casts = ['extra' => 'array'];

    public function classGroup(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class, 'class_group_id');
    }
}
